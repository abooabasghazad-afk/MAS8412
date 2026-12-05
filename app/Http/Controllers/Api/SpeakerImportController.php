<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ValidationAppError;
use App\Http\Controllers\Controller;
use App\Http\Requests\SpeakerImportRequest;
use App\Models\Room;
use App\Services\RoomService;
use App\Services\SpeakerService;
use App\Support\Mas;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SpeakerImportController extends Controller
{
    public function store(SpeakerImportRequest $request, int $roomId, RoomService $rooms, SpeakerService $speakers, Settings $settings): JsonResponse
    {
        $room = $rooms->getRoomForUser($roomId, $request->attributes->get('mas_user'));
        $rows = $request->validated()['speakers'];
        foreach ($rows as &$row) {
            $row['name'] = Mas::normalizePersianText(trim($row['name']));
            $row['description'] = Mas::normalizePersianText($row['description'] ?? '');
            if ($row['name'] === '' || mb_strlen($row['name']) > (int) $settings->get('max_speaker_name_length') || mb_strlen($row['description']) > (int) $settings->get('max_description_length')) {
                throw new ValidationAppError('نام یا توضیحات یکی از سخنرانان نامعتبر است.');
            }
        }
        unset($row);

        DB::transaction(function () use ($room, $rows, $speakers): void {
            $lockedRoom = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            $state = $lockedRoom->state()->first();
            if ($state && ($state->running || $state->awaiting_decision)) {
                throw new ValidationAppError('ابتدا تایمر اتاق را متوقف کنید.');
            }
            $empty = $lockedRoom->speakers()->with('timer')->where('name', '')->where('gender', '')->whereNull('age')
                ->where('description', '')->where('is_finished', false)
                ->whereDoesntHave('files')->whereDoesntHave('recordingSessions')->get()
                ->filter(fn ($speaker) => $speaker->presence_status === 'offline' && $speaker->timer
                    && (! $state || $state->current_speaker_id !== $speaker->id || (! $state->elapsed_ms && ! $state->overtime_ms))
                    && ! $speaker->timer->elapsed_ms && ! $speaker->timer->overtime_ms && ! $speaker->timer->started_at_ms)->values();
            if ($empty->count() < count($rows)) {
                throw new ValidationAppError('تعداد جای خالی و استفاده‌نشدهٔ سخنرانان کافی نیست. ابتدا ظرفیت اتاق را افزایش دهید.');
            }
            foreach ($rows as $index => $row) {
                $speakers->updateSpeaker($empty[$index], $row['name'], $row['gender'] ?? '', $row['age'] ?? null,
                    $row['description'], $row['speaking_seconds'] ?? null);
            }
        });

        return response()->json(['ok' => true, 'imported' => count($rows)]);
    }
}
