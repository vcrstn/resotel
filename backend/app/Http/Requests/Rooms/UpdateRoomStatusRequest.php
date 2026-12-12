<?php

namespace App\Http\Requests\Rooms;

use App\Enums\RoomStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('rooms.update_status') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('status') && is_string($this->input('status'))) {
            $normalized['status'] = strtolower(trim($this->input('status')));
        }

        if ($this->has('reason') && is_string($this->input('reason'))) {
            $trimmed = trim($this->input('reason'));
            $normalized['reason'] = $trimmed === '' ? null : $trimmed;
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
            'status' => ['required', 'string', Rule::enum(RoomStatus::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
