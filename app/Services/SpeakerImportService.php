<?php

namespace App\Services;

use App\Exceptions\AppError;
use App\Exceptions\QuotaExceededError;
use App\Exceptions\ValidationAppError;
use App\Models\CleanupQueue;
use App\Models\RecordingSession;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\SpeakerTimerState;
use App\Models\SpeechFile;
use App\Models\User;
use App\Support\Mas;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * ورود/خروج جدول سخنرانان از/به اکسل (XLSX) و CSV با سرستون‌های فارسی، انگلیسی
 * و عربی، پیش‌نمایش و اعتبارسنجی سطر‌به‌سطر پیش از ثبت نهایی.
 */
class SpeakerImportService
{
    /** ترتیب ستون‌های استاندارد خروجی و قالب نمونه. */
    public const COLUMNS = [
        'name', 'gender', 'age', 'speaking_seconds', 'description',
        'side', 'slogan', 'order', 'speaker_code', 'status', 'elapsed',
    ];

    private const HEADER_ALIASES = [
        'name' => ['name', 'full_name', 'fullname', 'speaker', 'speaker_name', 'نام', 'نام و نام خانوادگی', 'نام سخنران', 'نام کامل', 'الاسم', 'الاسم الكامل', 'اسم السخنران', 'المتحدث'],
        'gender' => ['gender', 'sex', 'جنسیت', 'جنس', 'الجنس', 'النوع'],
        'age' => ['age', 'سن', 'العمر', 'السن'],
        'speaking_seconds' => [
            'speaking_seconds', 'speaking_time', 'duration', 'time', 'time_seconds', 'seconds', 'limit',
            'زمان', 'زمان سخنرانی', 'مدت', 'مدت سخنرانی', 'مدت زمان', 'ثانیه', 'زمان (ثانیه یا mm:ss)', 'زمان سخنرانی (ثانیه یا mm:ss)',
            'الوقت', 'المدة', 'مدة التحدث', 'الزمن', 'duration (mm:ss or seconds)',
        ],
        'description' => ['description', 'bio', 'notes', 'note', 'توضیحات', 'عنوان', 'توضیح', 'یادداشت', 'ملاحظات', 'الوصف', 'البيانات'],
        'side' => ['side', 'group', 'team', 'stance', 'طرف', 'گروه', 'تیم', 'طرف مناظره', 'الطرف', 'المجموعة', 'الفريق', 'الجهة'],
        'slogan' => ['slogan', 'title', 'role', 'position', 'شعار', 'سمت', 'عنوان سخنرانی', 'الشعار', 'المنصب', 'المسمى'],
        'order' => ['order', 'order_index', 'turn', 'row', 'ترتیب', 'نوبت', 'ترتیب نوبت', 'ردیف', 'الترتيب', 'الدور'],
        'speaker_code' => ['speaker_code', 'code', 'access_code', 'کد', 'کد ورود', 'کد سخنران', 'کد دسترسی', 'رمز الدخول', 'كود', 'الكود'],
        'status' => ['status', 'state', 'وضعیت', 'الحالة'],
        'elapsed' => ['elapsed', 'elapsed_time', 'used_time', 'زمان مصرف‌شده', 'زمان صرف‌شده', 'الوقت المستغرق'],
    ];

    public function __construct(
        private readonly SpreadsheetService $spreadsheet,
        private readonly RoomService $roomService,
        private readonly QuotaService $quotas,
        private readonly Settings $settings,
    ) {
    }

    /** @return array<string, string> برچسب ستون‌ها به زبان انتخابی */
    public static function headers(string $locale = 'fa'): array
    {
        return match (Mas::normalizeLocale($locale)) {
            'en' => [
                'name' => 'Full Name', 'gender' => 'Gender', 'age' => 'Age',
                'speaking_seconds' => 'Duration (mm:ss or seconds)', 'description' => 'Description',
                'side' => 'Side / Group', 'slogan' => 'Slogan / Title', 'order' => 'Turn Order',
                'speaker_code' => 'Speaker Code', 'status' => 'Status', 'elapsed' => 'Time Used',
            ],
            'ar' => [
                'name' => 'الاسم الكامل', 'gender' => 'الجنس', 'age' => 'العمر',
                'speaking_seconds' => 'المدة (mm:ss أو ثوانٍ)', 'description' => 'ملاحظات',
                'side' => 'الطرف / المجموعة', 'slogan' => 'الشعار / المنصب', 'order' => 'ترتيب الدور',
                'speaker_code' => 'رمز المتحدث', 'status' => 'الحالة', 'elapsed' => 'الوقت المستغرق',
            ],
            default => [
                'name' => 'نام و نام خانوادگی', 'gender' => 'جنسیت', 'age' => 'سن',
                'speaking_seconds' => 'زمان سخنرانی (ثانیه یا mm:ss)', 'description' => 'توضیحات / عنوان',
                'side' => 'طرف / گروه', 'slogan' => 'شعار / سمت', 'order' => 'ترتیب نوبت',
                'speaker_code' => 'کد ورود سخنران', 'status' => 'وضعیت', 'elapsed' => 'زمان مصرف‌شده',
            ],
        };
    }

    public function buildExport(Room $room, string $format = 'xlsx', ?string $locale = null): string
    {
        $locale = Mas::normalizeLocale($locale ?? $room->locale ?? 'fa');
        $rtl = $locale !== 'en';
        $headers = self::headers($locale);
        $modeSettings = RoomModeService::modeSettings($room);
        $sideLabels = RoomModeService::sideLabels($room);

        $rows = [array_map(fn (string $col) => $headers[$col], self::COLUMNS)];
        $speakers = $room->speakers()->with('timer')->get();
        foreach ($speakers as $idx => $speaker) {
            if (trim($speaker->name) === '' && ! $speaker->is_finished) {
                // اسلات‌های کاملاً خالی در خروجی گزارش/جدول سخنرانان نمی‌آیند.
                continue;
            }
            $side = $speaker->side;
            if ($side === 'a' || $side === 'b') {
                $side = $sideLabels[$side];
            }
            $timer = $speaker->timer;
            $usedMs = (int) ($timer?->elapsed_ms ?? 0) + (int) ($timer?->overtime_ms ?? 0);
            $status = $speaker->is_finished
                ? ($rtl ? ($locale === 'ar' ? 'منتهٍ' : 'پایان‌یافته') : 'Finished')
                : ($rtl ? ($locale === 'ar' ? 'في الانتظار' : 'در انتظار') : 'Pending');

            $rows[] = [
                $speaker->name,
                $this->genderLabel($speaker->gender, $locale),
                $speaker->age,
                self::formatSecondsAsMinSec($speaker->speaking_seconds),
                $speaker->description,
                $side,
                $speaker->slogan,
                $idx + 1,
                $room->speaker_mode_enabled ? ($this->roomService->speakerCodeForOwner($speaker) ?? '') : '',
                $status,
                Mas::formatMsToMinSec($usedMs),
            ];
        }
        // حتی اگر هنوز سخنرانی نام‌گذاری نشده باشد، فایل خروجی قابل ویرایش و بازگردانی است.

        if ($format === 'csv') {
            return $this->spreadsheet->buildCsv($rows);
        }

        return $this->spreadsheet->buildXlsx([
            [
                'name' => $rtl ? ($locale === 'ar' ? 'المتحدثون' : 'سخنرانان') : 'Speakers',
                'rtl' => $rtl,
                'rows' => $rows,
                'widths' => [26, 12, 8, 24, 36, 14, 24, 12, 16, 14, 16],
                'autofilter' => true,
            ],
            $this->guideSheet($locale, $modeSettings),
        ]);
    }

    public function buildTemplate(Room $room, ?string $locale = null): string
    {
        $locale = Mas::normalizeLocale($locale ?? $room->locale ?? 'fa');
        $rtl = $locale !== 'en';
        $headers = self::headers($locale);
        $importColumns = ['name', 'gender', 'age', 'speaking_seconds', 'description', 'side', 'slogan', 'order'];
        $sampleSeconds = max(10, (int) $room->global_seconds);
        $sampleSide = $room->room_mode === 'debate' ? 'a' : '';

        $sampleRow1 = match ($locale) {
            'en' => ['Alice Johnson', 'female', 34, self::formatSecondsAsMinSec($sampleSeconds), 'Opening keynote', $sampleSide, 'Innovation for all', 1],
            'ar' => ['سارة أحمد', 'female', 30, self::formatSecondsAsMinSec($sampleSeconds), 'الكلمة الافتتاحية', $sampleSide, 'نحو مستقبل أفضل', 1],
            default => ['مثال: سارا احمدی', 'female', 30, self::formatSecondsAsMinSec($sampleSeconds), 'سخنرانی افتتاحیه', $sampleSide, '', 1],
        };
        $sampleRow2 = match ($locale) {
            'en' => ['Bob Smith', 'male', null, $sampleSeconds, 'Second speaker', $room->room_mode === 'debate' ? 'b' : '', '', 2],
            'ar' => ['محمد علي', 'male', null, $sampleSeconds, 'المتحدث الثاني', $room->room_mode === 'debate' ? 'b' : '', '', 2],
            default => ['مثال: علی رضایی', 'male', null, $sampleSeconds, '', $room->room_mode === 'debate' ? 'b' : '', '', 2],
        };

        return $this->spreadsheet->buildXlsx([
            [
                'name' => $rtl ? ($locale === 'ar' ? 'المتحدثون' : 'سخنرانان') : 'Speakers',
                'rtl' => $rtl,
                'rows' => [
                    array_map(fn (string $c) => $headers[$c], $importColumns),
                    $sampleRow1,
                    $sampleRow2,
                ],
                'widths' => [28, 12, 8, 26, 34, 14, 24, 12],
            ],
            $this->guideSheet($locale, RoomModeService::modeSettings($room)),
        ]);
    }

    /** @return array{name: string, rtl: bool, rows: list<list<string|int|null>>, widths: list<int>} */
    private function guideSheet(string $locale, array $modeSettings): array
    {
        $rows = match ($locale) {
            'en' => [
                ['Field', 'Allowed values / Notes'],
                ['Full Name', 'Required. Up to 120 characters. Completely empty rows are ignored.'],
                ['Gender', 'male, female, other (or leave empty). Persian/Arabic values are accepted too.'],
                ['Age', 'Optional integer between 1 and 120.'],
                ['Duration', 'mm:ss (e.g. 05:30), hh:mm:ss, or seconds (10 to 86400). Used in individual timing mode.'],
                ['Side / Group', 'For debates: a / pro / موافق or b / con / مخالف. Optional in other modes.'],
                ['Turn Order', 'Optional positive integer (1, 2, 3...). Rows without order keep their file order.'],
                ['Speaker Code', 'Export-only. Access codes are generated securely by the server on import.'],
                ['Import modes', 'append: fills empty slots first. replace: replaces the speaker list (only when timer is stopped and no recording is active).'],
            ],
            'ar' => [
                ['الحقل', 'القيم المسموح بها / ملاحظات'],
                ['الاسم الكامل', 'إلزامي، حتى 120 حرفاً. تُتجاهل الصفوف الفارغة تماماً.'],
                ['الجنس', 'male (ذكر)، female (أنثى)، other، أو اتركه فارغاً.'],
                ['العمر', 'اختياري، عدد صحيح بين 1 و120.'],
                ['المدة', 'بصيغة mm:ss (مثل 05:30) أو hh:mm:ss أو بالثواني (10 إلى 86400).'],
                ['الطرف / المجموعة', 'في المناظرة: a / مؤيد أو b / معارض. اختياري في باقي الأوضاع.'],
                ['ترتيب الدور', 'عدد صحيح موجب اختياري (1، 2، 3...).'],
                ['رمز المتحدث', 'للتصدير فقط؛ يولّد الخادم رموز دخول آمنة عند الاستيراد.'],
            ],
            default => [
                ['ستون', 'مقادیر مجاز / راهنما'],
                ['نام و نام خانوادگی', 'الزامی؛ حداکثر ۱۲۰ نویسه. سطرهای کاملاً خالی نادیده گرفته می‌شوند.'],
                ['جنسیت', 'مرد / زن / سایر یا male / female / other (اختیاری).'],
                ['سن', 'عدد صحیح بین ۱ تا ۱۲۰ (اختیاری). ارقام فارسی و عربی هم پذیرفته می‌شود.'],
                ['زمان سخنرانی', 'قالب دقیقه:ثانیه مثل 05:30 یا ساعت:دقیقه:ثانیه یا عدد ثانیه بین ۱۰ تا ۸۶۴۰۰.'],
                ['طرف / گروه', 'در مناظره: a / موافق یا b / مخالف. در سایر حالت‌ها نام گروه دلخواه (اختیاری).'],
                ['ترتیب نوبت', 'عدد صحیح مثبت (۱، ۲، ۳ ...). اگر خالی باشد به همان ترتیب فایل قرار می‌گیرند.'],
                ['کد ورود سخنران', 'فقط برای خروجی است؛ هنگام ورود اطلاعات، سامانه خودش کد امن می‌سازد.'],
                ['حالت افزودن (append)', 'ابتدا اسلات‌های خالی اتاق پر می‌شوند؛ در صورت کمبود ظرفیت می‌توانید افزایش خودکار ظرفیت را انتخاب کنید.'],
                ['حالت جایگزینی (replace)', 'فقط وقتی تایمر متوقف و ضبط فعالی وجود ندارد؛ کل فهرست با سطرهای فایل جایگزین می‌شود.'],
            ],
        };

        return [
            'name' => $locale === 'en' ? 'Guide' : ($locale === 'ar' ? 'دليل' : 'راهنما'),
            'rtl' => $locale !== 'en',
            'rows' => $rows,
            'widths' => [24, 90],
        ];
    }

    /**
     * تبدیل سطرهای خام اکسل به سطرهای اعتبارسنجی‌شده + فهرست خطاهای سطری.
     *
     * @param  list<list<string>>  $rawRows
     * @return array<string, mixed>
     */
    public function validateRows(Room $room, array $rawRows, string $mode = 'append', string $capacityPolicy = 'fit'): array
    {
        if ($rawRows === []) {
            throw new ValidationAppError('فایل اکسل خالی است.');
        }
        $headerRow = array_shift($rawRows);
        $columnMap = $this->mapHeaders($headerRow);
        if (! isset($columnMap['name'])) {
            throw new ValidationAppError(
                'ستون «نام و نام خانوادگی» در سطر اول فایل یافت نشد. لطفاً از قالب نمونه استفاده کنید.',
            );
        }

        $locale = Mas::normalizeLocale($room->locale ?: 'fa');
        $maxNameLen = (int) $this->settings->get('max_speaker_name_length', 120);
        $maxDescLen = (int) $this->settings->get('max_description_length', 4000);
        $valid = [];
        $errors = [];
        $warnings = [];
        $seenOrders = [];
        $invalidRowCount = 0;

        foreach ($rawRows as $idx => $raw) {
            $excelRow = $idx + 2; // سطر ۱ سرستون است
            $get = function (string $key) use ($columnMap, $raw): string {
                $col = $columnMap[$key] ?? null;

                return $col !== null ? trim((string) ($raw[$col] ?? '')) : '';
            };

            $allEmpty = true;
            foreach ($columnMap as $key => $colIdx) {
                if (in_array($key, ['speaker_code', 'status', 'elapsed'], true)) {
                    continue;
                }
                if (trim((string) ($raw[$colIdx] ?? '')) !== '') {
                    $allEmpty = false;
                    break;
                }
            }
            if ($allEmpty) {
                continue;
            }

            $rowErrors = [];
            $name = Mas::normalizeText($get('name'), $locale);
            if ($name === '') {
                $rowErrors[] = ['field' => 'name', 'message' => 'نام سخنران خالی است.'];
            } elseif (mb_strlen($name) > $maxNameLen) {
                $rowErrors[] = ['field' => 'name', 'message' => "نام سخنران نمی‌تواند بیش از {$maxNameLen} نویسه باشد."];
            }

            $genderRaw = mb_strtolower(Mas::normalizeText($get('gender'), $locale));
            $gender = match ($genderRaw) {
                '', '-' => '',
                'male', 'm', 'man', 'مرد', 'آقا', 'پسر', 'مذکر', 'ذكر', 'رجل' => 'male',
                'female', 'f', 'woman', 'زن', 'خانم', 'دختر', 'مؤنث', 'مونث', 'أنثى', 'انثى', 'امرأة' => 'female',
                'other', 'سایر', 'دیگر', 'آخر', 'اخر' => 'other',
                default => null,
            };
            if ($gender === null) {
                $rowErrors[] = ['field' => 'gender', 'message' => 'جنسیت نامعتبر است (مجاز: مرد / زن / سایر یا male / female / other).'];
            }

            $age = null;
            $ageRaw = Mas::toEnglishDigits($get('age'));
            if ($ageRaw !== '') {
                if (! preg_match('/^\d+$/', $ageRaw) || (int) $ageRaw < 1 || (int) $ageRaw > 120) {
                    $rowErrors[] = ['field' => 'age', 'message' => 'سن باید عدد صحیح بین ۱ تا ۱۲۰ باشد.'];
                } else {
                    $age = (int) $ageRaw;
                }
            }

            $speakingSeconds = null;
            $timeRaw = $get('speaking_seconds');
            if ($timeRaw !== '') {
                $speakingSeconds = self::parseDurationSeconds($timeRaw);
                if ($speakingSeconds === null || $speakingSeconds < 10 || $speakingSeconds > 86400) {
                    $rowErrors[] = ['field' => 'speaking_seconds', 'message' => 'زمان سخنرانی نامعتبر است (مثل 05:00 یا 300؛ بین ۱۰ تا ۸۶۴۰۰ ثانیه).'];
                }
            }

            $description = Mas::normalizeText($get('description'), $locale);
            if (mb_strlen($description) > $maxDescLen) {
                $rowErrors[] = ['field' => 'description', 'message' => 'توضیحات بیش از حداکثر طول مجاز است.'];
            }

            $side = RoomModeService::normalizeSide(Mas::normalizeText($get('side'), $locale));
            $slogan = mb_substr(Mas::normalizeText($get('slogan'), $locale), 0, 255);

            $order = null;
            $orderRaw = Mas::toEnglishDigits($get('order'));
            if ($orderRaw !== '') {
                if (! preg_match('/^\d+$/', $orderRaw) || (int) $orderRaw < 1) {
                    $rowErrors[] = ['field' => 'order', 'message' => 'ترتیب نوبت باید عدد صحیح مثبت باشد.'];
                } else {
                    $order = (int) $orderRaw;
                    if (isset($seenOrders[$order])) {
                        $warnings[] = [
                            'row' => $excelRow,
                            'field' => 'order',
                            'message' => "ترتیب {$order} تکراری است؛ ترتیب نهایی بر اساس فایل حفظ می‌شود.",
                        ];
                    }
                    $seenOrders[$order] = true;
                }
            }

            foreach ($rowErrors as $err) {
                $errors[] = ['row' => $excelRow, 'field' => $err['field'], 'message' => $err['message']];
            }
            if ($rowErrors !== []) {
                $invalidRowCount++;

                continue;
            }

            $valid[] = [
                'row' => $excelRow,
                'order' => $order,
                'seq' => count($valid),
                'name' => $name,
                'gender' => $gender ?? '',
                'age' => $age,
                'speaking_seconds' => $speakingSeconds,
                'description' => $description,
                'side' => $side,
                'slogan' => $slogan,
            ];
        }

        if ($valid !== [] && array_filter($valid, fn (array $r) => $r['order'] !== null) !== []) {
            usort($valid, function (array $a, array $b) {
                $oa = $a['order'] ?? PHP_INT_MAX;
                $ob = $b['order'] ?? PHP_INT_MAX;
                if ($oa === $ob) {
                    return $a['seq'] <=> $b['seq'];
                }

                return $oa <=> $ob;
            });
        }

        $owner = $room->owner ?? User::query()->find($room->owner_id);
        $maxCapacity = $this->quotas->maxRoomCapacity($owner);
        $existingSpeakers = $room->speakers()->get();
        $emptySlots = $existingSpeakers->filter(fn (Speaker $s) => trim($s->name) === '')->count();
        $incoming = count($valid);
        $requiredCapacity = $mode === 'replace'
            ? max(1, $incoming)
            : max((int) $room->capacity, $existingSpeakers->count() - $emptySlots + $incoming);

        $capacityError = null;
        if ($incoming === 0 && $errors === []) {
            $errors[] = ['row' => 0, 'field' => 'file', 'message' => 'هیچ سطر معتبری برای ورود در فایل یافت نشد.'];
        }
        if ($requiredCapacity > $maxCapacity) {
            $capacityError = "برای این تعداد سخنران ظرفیت {$requiredCapacity} لازم است؛ سقف مجاز حساب شما {$maxCapacity} نفر است.";
        } elseif ($mode === 'append' && $requiredCapacity > $room->capacity && $capacityPolicy !== 'expand') {
            $capacityError = "اسلات خالی کافی نیست ({$emptySlots} اسلات خالی در برابر {$incoming} سخنران). ظرفیت اتاق را به {$requiredCapacity} افزایش دهید یا گزینهٔ افزایش خودکار ظرفیت را بزنید.";
        }

        return [
            'rows' => $valid,
            'errors' => $errors,
            'warnings' => $warnings,
            'summary' => [
                'valid_rows' => $incoming,
                'invalid_rows_count' => $invalidRowCount,
                'field_errors_count' => count($errors),
                'mode' => $mode,
                'capacity_policy' => $capacityPolicy,
                'current_capacity' => (int) $room->capacity,
                'empty_slots' => $emptySlots,
                'required_capacity' => $requiredCapacity,
                'max_capacity' => $maxCapacity,
                'capacity_error' => $capacityError,
            ],
        ];
    }

    /** @return array<string, int> canonical_key => column_index */
    private function mapHeaders(array $headerRow): array
    {
        $normalizedAliases = [];
        foreach (self::HEADER_ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                $normalizedAliases[self::normalizeHeader($alias)] = $key;
            }
        }
        // برچسب‌های خروجی هر سه زبان هم مستقیماً شناسایی می‌شوند.
        foreach (['fa', 'en', 'ar'] as $loc) {
            foreach (self::headers($loc) as $key => $label) {
                $normalizedAliases[self::normalizeHeader($label)] = $key;
            }
        }

        $map = [];
        foreach ($headerRow as $idx => $header) {
            $norm = self::normalizeHeader((string) $header);
            if ($norm !== '' && isset($normalizedAliases[$norm]) && ! isset($map[$normalizedAliases[$norm]])) {
                $map[$normalizedAliases[$norm]] = (int) $idx;
            }
        }

        return $map;
    }

    private static function normalizeHeader(string $header): string
    {
        $h = mb_strtolower(Mas::normalizePersianText($header));
        $h = preg_replace('/[\s_\-()*\/\\\\:：]+/u', '', $h) ?? $h;

        return $h;
    }

    /** mm:ss یا hh:mm:ss یا ثانیه (با پشتیبانی ارقام فارسی/عربی و اعداد اعشاری اکسل مثل 300.0) */
    public static function parseDurationSeconds(string $raw): ?int
    {
        $s = Mas::toEnglishDigits(trim($raw));
        $s = str_replace(['٫', ','], '.', $s);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d+):([0-5]?\d)(?::([0-5]?\d(?:\.\d+)?))?$/', $s, $m)) {
            if (isset($m[3]) && $m[3] !== '') {
                return ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (int) round((float) $m[3]);
            }

            return ((int) $m[1]) * 60 + (int) $m[2];
        }
        if (preg_match('/^\d+(?:\.\d+)?$/', $s)) {
            return (int) round((float) $s);
        }

        return null;
    }

    public static function formatSecondsAsMinSec(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private function genderLabel(string $gender, string $locale): string
    {
        if ($gender === '') {
            return '';
        }
        $labels = match ($locale) {
            'en' => ['male' => 'male', 'female' => 'female', 'other' => 'other'],
            'ar' => ['male' => 'ذكر', 'female' => 'أنثى', 'other' => 'آخر'],
            default => ['male' => 'مرد', 'female' => 'زن', 'other' => 'سایر'],
        };

        return $labels[$gender] ?? $gender;
    }

    /**
     * ثبت نهایی ورود سخنرانان (تراکنش اتمیک).
     *
     * @return array<string, mixed>
     */
    public function commit(
        Room $roomParam,
        array $validRows,
        string $mode,
        string $capacityPolicy,
        User $actor,
        string $ip = '',
    ): array {
        if (! in_array($mode, ['append', 'replace'], true)) {
            throw new ValidationAppError('حالت ورود اطلاعات نامعتبر است.');
        }

        $room = DB::transaction(function () use ($roomParam, $validRows, $mode, $capacityPolicy, $actor, $ip) {
            $room = Room::query()->where('id', $roomParam->id)->lockForUpdate()->firstOrFail();
            $owner = User::query()->where('id', $room->owner_id)->lockForUpdate()->firstOrFail();
            $state = $room->state()->lockForUpdate()->first();
            $now = Mas::nowMs();
            $modeSettings = RoomModeService::modeSettings($room);
            $forceGlobalTime = $room->timing_mode !== 'individual'
                || ($room->room_mode === 'election' && ! empty($modeSettings['equal_time']));

            $activeRecording = RecordingSession::query()
                ->where('room_id', $room->id)
                ->whereIn('status', ['recording', 'paused', 'finalizing'])
                ->exists();

            if ($mode === 'replace' && (($state && $state->running) || $activeRecording)) {
                throw new AppError(
                    'برای جایگزینی فهرست سخنرانان، ابتدا تایمر را متوقف و ضبط‌های فعال را پایان دهید.',
                    code: 'ACTIVE_SESSION_BLOCKS_REPLACE',
                    statusCode: 409,
                );
            }

            $speakers = $room->speakers()->orderBy('order_index')->get()->values();
            $maxCapacity = $this->quotas->maxRoomCapacity($owner);
            $locale = Mas::normalizeLocale($room->locale ?: 'fa');

            $fillSpeaker = function (Speaker $speaker, array $row) use ($room, $now, $locale, $forceGlobalTime, $mode): Speaker {
                $speaker->name = Mas::normalizeText($row['name'], $locale);
                $speaker->gender = $row['gender'] ?? '';
                $speaker->age = $row['age'] ?? null;
                $speaker->description = Mas::normalizeText($row['description'] ?? '', $locale);
                $speaker->side = $row['side'] ?? '';
                $speaker->slogan = $row['slogan'] ?? '';
                if (! $forceGlobalTime && ! empty($row['speaking_seconds'])) {
                    $speaker->speaking_seconds = (int) $row['speaking_seconds'];
                } elseif ($forceGlobalTime) {
                    $speaker->speaking_seconds = (int) $room->global_seconds;
                }
                if ($mode === 'replace') {
                    $speaker->is_finished = false;
                    $speaker->finished_at_ms = 0;
                    $speaker->speaker_session_hash = null;
                    $speaker->presence_status = 'offline';
                    $speaker->presence_last_seen_at_ms = 0;
                    $speaker->hand_raised_at_ms = 0;
                    $speaker->speaker_code_hash = null;
                    $speaker->speaker_code_encrypted = null;
                }
                $speaker->updated_at_ms = $now;
                $speaker->save();

                if ($mode === 'replace') {
                    SpeakerTimerState::query()->updateOrCreate(
                        ['room_id' => $room->id, 'speaker_id' => $speaker->id],
                        ['elapsed_ms' => 0, 'overtime_ms' => 0, 'started_at_ms' => 0, 'updated_at_ms' => $now],
                    );
                }
                if ($room->speaker_mode_enabled) {
                    $this->roomService->ensureSpeakerCode($room, $speaker);
                }

                return $speaker;
            };

            $createSlot = function (int $orderIndex) use ($room, $now): Speaker {
                $speaker = Speaker::create([
                    'room_id' => $room->id,
                    'order_index' => $orderIndex,
                    'name' => '',
                    'gender' => '',
                    'age' => null,
                    'description' => '',
                    'side' => '',
                    'slogan' => '',
                    'speaking_seconds' => $room->global_seconds,
                    'is_finished' => false,
                    'finished_at_ms' => 0,
                    'created_at_ms' => $now,
                    'updated_at_ms' => $now,
                ]);
                SpeakerTimerState::create([
                    'room_id' => $room->id,
                    'speaker_id' => $speaker->id,
                    'elapsed_ms' => 0,
                    'overtime_ms' => 0,
                    'started_at_ms' => 0,
                    'updated_at_ms' => $now,
                    'version' => 1,
                ]);

                return $speaker;
            };

            if ($mode === 'append') {
                $emptySlots = $speakers->filter(fn (Speaker $s) => trim($s->name) === '')->values();
                $namedCount = $speakers->count() - $emptySlots->count();
                $required = $namedCount + count($validRows);
                if ($required > $maxCapacity) {
                    throw new QuotaExceededError("تعداد سخنرانان از سقف مجاز ظرفیت حساب ({$maxCapacity}) بیشتر است.");
                }
                if ($required > $room->capacity) {
                    if ($capacityPolicy !== 'expand') {
                        throw new ValidationAppError("ظرفیت اتاق کافی نیست؛ ظرفیت را به {$required} افزایش دهید.");
                    }
                    for ($i = $speakers->count(); $i < $required; $i++) {
                        $emptySlots->push($createSlot($i));
                    }
                    $room->capacity = $required;
                }
                foreach ($validRows as $i => $row) {
                    $fillSpeaker($emptySlots[$i], $row);
                }
            } else { // replace
                $required = count($validRows);
                if ($required < 1 || $required > $maxCapacity) {
                    throw new QuotaExceededError("تعداد سخنرانان باید بین ۱ تا {$maxCapacity} باشد.");
                }
                // حذف فایل‌های اختصاصی سخنرانان جایگزین‌شده و آزادسازی سهمیهٔ فضا
                $deletedBytes = 0;
                foreach ($speakers as $sp) {
                    foreach (SpeechFile::query()->where('speaker_id', $sp->id)->where('upload_type', 'speaker')->get() as $f) {
                        $deletedBytes += (int) $f->size_bytes;
                        CleanupQueue::enqueue($f->backend, $f->storage_key, 'speaker_replaced');
                        $f->delete();
                    }
                }
                if ($deletedBytes > 0) {
                    $room->storage_used_bytes = max(0, $room->storage_used_bytes - $deletedBytes);
                    $owner->storage_used_bytes = max(0, $owner->storage_used_bytes - $deletedBytes);
                    $owner->save();
                }

                for ($i = 0; $i < $required; $i++) {
                    $target = $speakers[$i] ?? $createSlot($i);
                    $fillSpeaker($target, $validRows[$i]);
                }
                // حذف اسلات‌های مازاد با جابه‌جایی موقت order_index برای حفظ قید یکتایی
                for ($i = $required; $i < $speakers->count(); $i++) {
                    $extra = $speakers[$i];
                    $extra->order_index = 200000 + $i;
                    $extra->save();
                    $extra->delete();
                }
                $room->capacity = $required;
                if ($state) {
                    $first = $room->speakers()->orderBy('order_index')->first();
                    $state->current_speaker_id = $first?->id;
                    $state->current_index = 0;
                    $state->running = false;
                    $state->awaiting_decision = false;
                    $state->started_at_ms = 0;
                    $state->elapsed_ms = 0;
                    $state->overtime_ms = 0;
                    $state->stop_reason = '';
                    $state->phase = 'main';
                    $state->phase_running = false;
                    $state->phase_started_at_ms = 0;
                    $state->phase_elapsed_ms = 0;
                    $state->soft_time_up = false;
                    $state->version += 1;
                    $state->updated_at_ms = $now;
                    $state->save();
                }
            }

            if (in_array($room->order_mode, ['alpha', 'age'], true)
                && array_filter($validRows, fn (array $r) => ($r['order'] ?? null) !== null) === []) {
                RoomService::applyRoomSpeakerOrder($room);
            }

            if ($state) {
                $ordered = $room->speakers()->orderBy('order_index')->get();
                $pos = $ordered->search(fn (Speaker $s) => $s->id === $state->current_speaker_id);
                $state->current_index = $pos === false ? 0 : (int) $pos;
                $state->version += 1;
                $state->updated_at_ms = $now;
                $state->save();
            }

            $room->version += 1;
            $room->updated_at_ms = $now;
            $room->save();

            AuditLogger::log(
                'speakers_imported',
                actorUserId: $actor->id,
                actorUsername: $actor->username,
                targetType: 'room',
                targetId: (string) $room->id,
                detail: ['mode' => $mode, 'count' => count($validRows), 'capacity' => $room->capacity],
                ip: $ip,
            );

            return $room;
        });

        $this->realtimeNotify($room->id);

        return [
            'imported_count' => count($validRows),
            'capacity' => (int) $room->capacity,
            'speakers' => $room->speakers()->with('timer')->orderBy('order_index')->get()->map(
                fn (Speaker $s) => \App\Presenters\MasPresenter::ownerSpeaker(
                    $s,
                    $room->speaker_mode_enabled ? $this->roomService->speakerCodeForOwner($s) : null,
                ),
            )->all(),
        ];
    }

    private function realtimeNotify(int $roomId): void
    {
        app(RealtimeService::class)->publish("room:{$roomId}", 'room.changed', ['room_id' => $roomId, 'reason' => 'speakers_imported']);
    }
}
