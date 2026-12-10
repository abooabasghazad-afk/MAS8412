<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Services\RoomService;
use App\Services\SpeakerExcelService;
use App\Support\SimpleXlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** ورود و خروج سخنرانان با فایل اکسل. */
class SpeakerExcelController extends Controller
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly SpeakerExcelService $excel,
    ) {
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $rows = [
            ['name', 'gender', 'age', 'description', 'speaking_seconds'],
            ['نام نمونه', 'male', 30, 'توضیحات نمونه', 300],
            ['Sample Speaker', 'female', 28, 'Sample description', 240],
        ];
        $path = $this->tempXlsxPath('mas_tpl_');
        SimpleXlsx::write($rows, $path);

        return response()->download($path, 'speakers-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function export(Request $request, int $roomId): BinaryFileResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $rows = $this->excel->buildExport($room);
        $path = $this->tempXlsxPath('mas_speakers_');
        SimpleXlsx::write($rows, $path);
        $safeName = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', $room->name) ?: 'room';

        return response()->download($path, "speakers-{$safeName}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function import(Request $request, int $roomId): JsonResponse
    {
        $room = $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            throw new ValidationAppError('فایل اکسل نامعتبر است.');
        }
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension !== 'xlsx') {
            throw new ValidationAppError('فقط فایل اکسل با پسوند xlsx پشتیبانی می‌شود.');
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new ValidationAppError('حجم فایل اکسل نباید بیش از ۱۰ مگابایت باشد.');
        }
        $mode = (string) $request->input('mode', 'add');
        $speakers = $this->excel->parse((string) $file->getRealPath());
        $result = $this->excel->import($room, $speakers, $mode, $this->roomService);

        return response()->json(['ok' => true, ...$result]);
    }

    /** پیش‌نمایش بدون ذخیره؛ فرانت‌اند پیش از انتخاب جایگزینی/افزودن نمایش می‌دهد. */
    public function preview(Request $request, int $roomId): JsonResponse
    {
        $this->roomService->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            throw new ValidationAppError('فایل اکسل نامعتبر است.');
        }
        if (strtolower((string) $file->getClientOriginalExtension()) !== 'xlsx') {
            throw new ValidationAppError('فقط فایل اکسل با پسوند xlsx پشتیبانی می‌شود.');
        }
        $speakers = $this->excel->parse((string) $file->getRealPath());

        return response()->json([
            'ok' => true,
            'count' => count($speakers),
            'preview' => array_slice($speakers, 0, 20),
        ]);
    }

    public function template(): Response
    {
        return $this->downloadTemplate();
    }

    private function tempXlsxPath(string $prefix): string
    {
        $base = tempnam(sys_get_temp_dir(), $prefix);
        if ($base !== false) {
            @unlink($base);

            return $base.'.xlsx';
        }

        return sys_get_temp_dir().'/'.$prefix.bin2hex(random_bytes(6)).'.xlsx';
    }
}
