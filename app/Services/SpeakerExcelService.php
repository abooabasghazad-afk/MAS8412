<?php

namespace App\Services;

use App\Exceptions\ValidationAppError;
use App\Models\CleanupQueue;
use App\Models\Room;
use App\Models\Speaker;
use App\Models\SpeakerTimerState;
use App\Models\SpeechFile;
use App\Support\Mas;
use App\Support\SimpleXlsx;
use Illuminate\Support\Facades\DB;

/**
 * ورود/خروج سخنرانان با فایل اکسل (.xlsx).
 * ستون‌ها: name، gender، age، description، speaking_seconds
 */
class SpeakerExcelService
{
    private const HEADER_ALIASES = [
        'name' => ['name', 'speaker', 'full name', 'نام', 'نام سخنران', 'اسم', 'الاسم', 'الاسم الكامل', 'المتحدث'],
        'gender' => ['gender', 'sex', 'جنسیت', 'جنس', 'الجنس'],
        'age' => ['age', 'سن', 'العمر'],
        'description' => ['description', 'bio', 'توضیحات', 'توضیح', 'الوصف', 'نبذة'],
        'speaking_seconds' => [
            'speaking time', 'speaking_seconds', 'speaking time (seconds)', 'time', 'duration',
            'زمان سخنرانی', 'مدت سخنرانی', 'زمان', 'زمان (ثانیه)', 'وقت التحدث', 'المدة',
        ],
        'team' => ['team', 'تیم', 'الفريق'],
        'is_candidate' => ['candidate', 'is_candidate', 'نامزد', 'مرشح'],
    ];

    /**
     * خواندن و نرمال‌سازی ردیف‌های اکسل.
     *
     * @return list<array{name: string, gender: string, age: ?int, description: string, speaking_seconds: ?int, team: string, is_candidate: bool}>
     */
    public function parse(string $path): array
    {
        $rows = SimpleXlsx::read($path);
        if ($rows === []) {
            throw new ValidationAppError('فایل اکسل نامعتبر است.');
        }

        // یافتن ردیف سرستون در ۵ ردیف اول
        $headerIndex = null;
        $mapping = [];
        for ($i = 0; $i < min(5, count($rows)); $i++) {
            $candidate = $this->mapHeader($rows[$i]);
            if (isset($candidate['name'])) {
                $headerIndex = $i;
                $mapping = $candidate;
                break;
            }
        }
        if ($headerIndex === null) {
            throw new ValidationAppError('ستون‌های فایل اکسل کامل نیست.');
        }

        $speakers = [];
        for ($i = $headerIndex + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $name = isset($mapping['name']) ? trim((string) ($row[$mapping['name']] ?? '')) : '';
            if ($name === '' && $this->rowIsEmpty($row)) {
                continue;
            }
            $speakers[] = [
                'name' => mb_substr($name, 0, 120),
                'gender' => $this->normalizeGender(isset($mapping['gender']) ? (string) ($row[$mapping['gender']] ?? '') : ''),
                'age' => $this->parseAge(isset($mapping['age']) ? (string) ($row[$mapping['age']] ?? '') : ''),
                'description' => mb_substr(isset($mapping['description']) ? trim((string) ($row[$mapping['description']] ?? '')) : '', 0, 20000),
                'speaking_seconds' => $this->parseSeconds(isset($mapping['speaking_seconds']) ? (string) ($row[$mapping['speaking_seconds']] ?? '') : ''),
                'team' => mb_substr(isset($mapping['team']) ? trim((string) ($row[$mapping['team']] ?? '')) : '', 0, 64),
                'is_candidate' => $this->parseBool(isset($mapping['is_candidate']) ? (string) ($row[$mapping['is_candidate']] ?? '') : ''),
            ];
        }

        if ($speakers === []) {
            throw new ValidationAppError('هیچ سخنرانی در فایل اکسل یافت نشد.');
        }

        return $speakers;
    }

    /**
     * وارد کردن سخنرانان: حالت replace همه را جایگزین می‌کند و add اضافه می‌کند.
     *
     * @param  list<array<string, mixed>>  $speakers
     * @return array{imported: int, mode: string, total: int}
     */
    public function import(Room $roomParam, array $speakers, string $mode, RoomService $roomService): array
    {
        if (! in_array($mode, ['replace', 'add'], true)) {
            throw new ValidationAppError('حالت ورود اطلاعات نامعتبر است.');
        }

        return DB::transaction(function () use ($roomParam, $speakers, $mode, $roomService) {
            $room = Room::query()->where('id', $roomParam->id)->lockForUpdate()->firstOrFail();
            $now = Mas::nowMs();

            if ($mode === 'replace') {
                $existingSpeakerIds = Speaker::query()->where('room_id', $room->id)->pluck('id')->all();
                foreach (SpeechFile::query()->where('room_id', $room->id)->whereIn('speaker_id', $existingSpeakerIds)->get() as $file) {
                    $room->storage_used_bytes = max(0, $room->storage_used_bytes - $file->size_bytes);
                    CleanupQueue::enqueue($file->backend, $file->storage_key, 'excel_reimport');
                    $file->delete();
                }
                Speaker::query()->where('room_id', $room->id)->delete();
            }

            $current = Speaker::query()->where('room_id', $room->id)->count();
            $available = (int) $room->capacity - $current;
            if (count($speakers) > $available) {
                throw new ValidationAppError(
                    "ظرفیت اتاق ({$room->capacity} نفر) اجازهٔ افزودن این تعداد سخنران را نمی‌دهد. "
                    ."برای افزودن، ابتدا ظرفیت اتاق را افزایش دهید."
                );
            }

            $index = $current;
            foreach ($speakers as $data) {
                $secs = $room->timing_mode === 'individual' && ! empty($data['speaking_seconds'])
                    ? (int) $data['speaking_seconds']
                    : (int) $room->global_seconds;
                $speaker = Speaker::create([
                    'room_id' => $room->id,
                    'order_index' => $index++,
                    'name' => Mas::normalizePersianText((string) ($data['name'] ?? '')),
                    'gender' => (string) ($data['gender'] ?? ''),
                    'age' => $data['age'] ?? null,
                    'description' => Mas::normalizePersianText((string) ($data['description'] ?? '')),
                    'team' => (string) ($data['team'] ?? ''),
                    'is_candidate' => (bool) ($data['is_candidate'] ?? false),
                    'speaking_seconds' => max(10, min(86400, $secs)),
                    'is_finished' => false,
                    'finished_at_ms' => 0,
                    'presence_status' => 'offline',
                    'presence_last_seen_at_ms' => 0,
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
                if ($room->speaker_mode_enabled) {
                    $roomService->ensureSpeakerCode($room, $speaker);
                }
            }

            // همگام‌سازی وضعیت جاری با اولین سخنران
            $state = $room->state()->first();
            if ($state) {
                $first = Speaker::query()->where('room_id', $room->id)->orderBy('order_index')->first();
                $state->current_speaker_id = $first?->id;
                $state->current_index = 0;
                $state->running = false;
                $state->awaiting_decision = false;
                $state->started_at_ms = 0;
                $state->elapsed_ms = 0;
                $state->overtime_ms = 0;
                $state->stop_reason = 'switched';
                $state->version += 1;
                $state->updated_at_ms = $now;
                $state->save();
            }

            $room->updated_at_ms = $now;
            $room->version += 1;
            $room->save();
            $total = Speaker::query()->where('room_id', $room->id)->count();

            return ['imported' => count($speakers), 'mode' => $mode, 'total' => $total];
        });
    }

    public function buildExport(Room $room): array
    {
        $rows = [[
            'name', 'gender', 'age', 'description', 'speaking_seconds', 'team', 'is_candidate',
        ]];
        foreach ($room->speakers()->orderBy('order_index')->get() as $speaker) {
            $rows[] = [
                (string) $speaker->name,
                (string) $speaker->gender,
                $speaker->age ?? '',
                (string) $speaker->description,
                (int) $speaker->speaking_seconds,
                (string) ($speaker->team ?? ''),
                $speaker->is_candidate ? 'yes' : 'no',
            ];
        }

        return $rows;
    }

    /** @param list<string> $row @return array<string, int> */
    private function mapHeader(array $row): array
    {
        $map = [];
        foreach ($row as $index => $cell) {
            $value = mb_strtolower(trim((string) $cell));
            // حذف واحدهای داخل پرانتز مثل «(ثانیه)»
            $clean = trim(preg_replace('/\(.*?\)/u', '', $value) ?? $value);
            foreach (self::HEADER_ALIASES as $key => $aliases) {
                if (in_array($value, $aliases, true) || in_array($clean, $aliases, true)) {
                    if (! isset($map[$key])) {
                        $map[$key] = $index;
                    }
                }
            }
        }

        return $map;
    }

    /** @param list<string> $row */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeGender(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $map = [
            'male' => 'male', 'm' => 'male', 'مرد' => 'male', 'ذكر' => 'male', 'رجل' => 'male',
            'female' => 'female', 'f' => 'female', 'زن' => 'female', 'أنثى' => 'female', 'انثى' => 'female', 'امرأة' => 'female',
            'other' => 'other', 'سایر' => 'other', 'دیگر' => 'other', 'آخر' => 'other',
        ];

        return $map[$value] ?? '';
    }

    private function parseAge(string $value): ?int
    {
        $value = trim($value);
        if ($value === '' || preg_match('/\d+/', $value, $m) !== 1) {
            return null;
        }
        $age = (int) $m[0];

        return ($age >= 1 && $age <= 120) ? $age : null;
    }

    /** پشتیبانی از ثانیه خالص یا قالب mm:ss (و hh:mm:ss). */
    private function parseSeconds(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d+(\.\d+)?$/', $value) === 1) {
            return max(10, min(86400, (int) round((float) $value)));
        }
        if (preg_match('/^(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?$/', $value, $m) === 1) {
            $seconds = isset($m[3])
                ? ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (int) $m[3]
                : ((int) $m[1]) * 60 + (int) $m[2];

            return max(10, min(86400, $seconds));
        }

        return null;
    }

    private function parseBool(string $value): bool
    {
        $value = mb_strtolower(trim($value));

        return in_array($value, ['1', 'yes', 'true', 'بله', 'نعم', 'درست'], true);
    }
}
