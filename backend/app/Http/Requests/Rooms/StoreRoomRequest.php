<?php

namespace App\Http\Requests\Rooms;

use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Models\RoomType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRoomRequest extends FormRequest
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

        if ($this->has('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $normalized['description'] = $trimmed === '' ? null : $trimmed;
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
        return [
            'room_type_id' => [
                'required',
                'integer',
                Rule::exists('room_types', 'id')->whereNull('deleted_at'),
            ],
            'room_number' => [
                'required',
                'string',
                'max:10',
                Rule::unique('rooms', 'room_number'),
            ],
            'floor' => ['required', 'integer', 'min:-5', 'max:200'],
            'status' => [
                'sometimes',
                'string',
                Rule::in([
                    RoomStatus::AVAILABLE->value,
                    RoomStatus::CLEANING->value,
                    RoomStatus::MAINTENANCE->value,
                    RoomStatus::INACTIVE->value,
                ]),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('room_type_id')) {
                    return;
                }

                $roomType = RoomType::query()->find($this->input('room_type_id'));
                if ($roomType && $roomType->status !== RoomTypeStatus::ACTIVE) {
                    $validator->errors()->add(
                        'room_type_id',
                        'New physical rooms must be assigned to an active room type.'
                    );
                }
            },
        ];
    }
}
