<?php

namespace App\Http\Requests\RoomTypes;

use App\Enums\RoomTypeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('room_types.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['name', 'bed_type', 'description'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $field === 'description' && $trimmed === '' ? null : $trimmed;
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
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('room_types', 'name')],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'max_occupancy' => ['required', 'integer', 'min:1', 'max:255'],
            'bed_type' => ['required', 'string', 'max:50'],
            'status' => ['sometimes', 'string', Rule::enum(RoomTypeStatus::class)],
        ];
    }
}
