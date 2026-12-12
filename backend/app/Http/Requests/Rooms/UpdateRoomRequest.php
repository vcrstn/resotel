<?php

namespace App\Http\Requests\Rooms;

use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\RoomStatusService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('rooms.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('room_number') && is_string($this->input('room_number'))) {
            $normalized['room_number'] = trim($this->input('room_number'));
        }

        foreach (['description', 'status_reason'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('status') && is_string($this->input('status'))) {
            $normalized['status'] = strtolower(trim($this->input('status')));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Room $room */
        $room = $this->route('room');

        return [
            'room_type_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('room_types', 'id')->whereNull('deleted_at'),
            ],
            'room_number' => [
                'sometimes',
                'required',
                'string',
                'max:10',
                Rule::unique('rooms', 'room_number')->ignore($room->id),
            ],
            'floor' => ['sometimes', 'required', 'integer', 'min:-5', 'max:200'],
            'status' => ['sometimes', 'required', 'string', Rule::enum(RoomStatus::class)],
            'status_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->exists('room_type_id') || $validator->errors()->has('room_type_id')) {
                    return;
                }

                /** @var Room $room */
                $room = $this->route('room');
                $newRoomTypeId = (int) $this->input('room_type_id');

                if ($newRoomTypeId === (int) $room->room_type_id) {
                    return;
                }

                $statusService = app(RoomStatusService::class);
                if ($room->status === RoomStatus::OCCUPIED || $statusService->hasActiveReservation($room)) {
                    $validator->errors()->add(
                        'room_type_id',
                        'Cannot change room type while the room is occupied or assigned to an active reservation.'
                    );

                    return;
                }

                $newRoomType = RoomType::query()->find($newRoomTypeId);
                if ($newRoomType && $newRoomType->status !== RoomTypeStatus::ACTIVE) {
                    $validator->errors()->add(
                        'room_type_id',
                        'Reassigned room type must be active.'
                    );
                }
            },
        ];
    }
}
