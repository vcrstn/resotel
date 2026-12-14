<?php

namespace App\Http\Requests\FrontDesk;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignRoomsRequest extends FormRequest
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
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.reservation_room_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('reservation_rooms', 'id'),
            ],
            'assignments.*.room_id' => [
                'required',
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
            'assignments.*.reservation_room_id.distinct' => 'Each reservation room line may only appear once in the assignment list.',
            'assignments.*.room_id.distinct' => 'The same physical room cannot be assigned to multiple room lines.',
        ];
    }
}
