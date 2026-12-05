<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Services\QuotaService;
use App\Services\RoomService;
use App\Services\SecurityService;
use App\Services\SpeakerImportService;
use App\Services\SpreadsheetService;
use App\Support\Mas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** ورود و خروج جدول سخنرانان از روی اکسل (XLSX) و CSV. */
class SpeakerSpreadsheetController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly SpeakerImportService $imports,
        private readonly SpreadsheetService $spreadsheet,
        private readonly SecurityService $security,
        private readonly QuotaService $quotas,
    ) {
    }

    public function export(Request $request, int $roomId): Response
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $locale = $request->query('lang');
        $content = $this->imports->buildExport(
            $room,
            $format,
            is_string($locale) && $locale !== '' ? $locale : null,
        );
        $slug = 'mas-room-'.$room->id.'-speakers.'.$format;

        return new Response($content, 200, [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$slug.'"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function template(Request $request, int $roomId): Response
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $locale = $request->query('lang');
        $content = $this->imports->buildTemplate(
            $room,
            is_string($locale) && $locale !== '' ? $locale : null,
        );

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="mas-speakers-template-'.$room->id.'.xlsx"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function import(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $uploaded = $request->file('file');
        if (! $uploaded) {
            throw new ValidationAppError('فایل اکسل ارسال نشده است.');
        }
        if ($uploaded->getSize() > min(5 * 1024 * 1024, $this->quotas->maxUploadBytes())) {
            throw new ValidationAppError('حجم فایل اکسل نمی‌تواند بیش از ۵ مگابایت باشد.');
        }
        $ext = strtolower((string) $uploaded->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv'], true)) {
            throw new ValidationAppError('فقط فایل با فرمت .xlsx یا .csv پذیرفته می‌شود.');
        }

        $mode = (string) $request->input('mode', 'append');
        if (! in_array($mode, ['append', 'replace'], true)) {
            throw new ValidationAppError('حالت ورود اطلاعات باید append یا replace باشد.');
        }
        $capacityPolicy = (string) $request->input('capacity_policy', 'fit');
        if (! in_array($capacityPolicy, ['fit', 'expand'], true)) {
            throw new ValidationAppError('سیاست ظرفیت نامعتبر است.');
        }
        $dryRun = filter_var($request->input('dry_run', 'true'), FILTER_VALIDATE_BOOL);

        $rawRows = $this->spreadsheet->readRows(
            $uploaded->getRealPath(),
            $uploaded->getClientOriginalName() ?: 'speakers.'.$ext,
        );
        $preview = $this->imports->validateRows($room, $rawRows, $mode, $capacityPolicy);
        $hasErrors = $preview['errors'] !== [] || $preview['summary']['capacity_error'] !== null;

        if ($dryRun) {
            return response()->json([
                'ok' => true,
                'dry_run' => true,
                'can_commit' => ! $hasErrors,
                'summary' => $preview['summary'],
                'rows' => $preview['rows'],
                'errors' => $preview['errors'],
                'warnings' => $preview['warnings'],
            ]);
        }

        if ($hasErrors) {
            throw new ValidationAppError(
                $preview['summary']['capacity_error']
                    ?? ($preview['errors'][0]['message'] ?? 'فایل دارای خطاست؛ لطفاً خطاها را برطرف کنید.'),
                code: $preview['summary']['capacity_error'] ? 'IMPORT_CAPACITY_ERROR' : 'IMPORT_VALIDATION_ERROR',
                details: [
                    'errors' => array_slice($preview['errors'], 0, 50),
                    'summary' => $preview['summary'],
                ],
            );
        }

        $result = $this->imports->commit(
            $room,
            $preview['rows'],
            $mode,
            $capacityPolicy,
            $request->attributes->get('mas_user'),
            $this->security->extractClientIp($request),
        );

        return response()->json([
            'ok' => true,
            'dry_run' => false,
            'warnings' => $preview['warnings'],
            ...$result,
        ]);
    }
}
