<?php

namespace App\Http\Requests\FrontDesk;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('front_desk.check_in') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'room_assignments' => ['sometimes', 'array', 'min:1'],
            'room_assignments.*.reservation_room_id' => [
                'required_with:room_assignments',
                'integer',
                'distinct',
                Rule::exists('reservation_rooms', 'id'),
            ],
            'room_assignments.*.room_id' => [
                'required_with:room_assignments',
                'integer',
                'distinct',
                Rule::exists('rooms', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'room_assignments.*.reservation_room_id.distinct' => 'Each reservation room line may only appear once in room assignments.',
            'room_assignments.*.room_id.distinct' => 'The same physical room cannot be assigned to multiple room lines.',
        ];
    }
}
