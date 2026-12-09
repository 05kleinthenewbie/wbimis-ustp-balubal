<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use Illuminate\Foundation\Http\FormRequest;

class AssignStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobRequest|null $jobRequest */
        $jobRequest = $this->route('jobRequest');

        return $jobRequest !== null
            && ($this->user()?->can('assignStaff', $jobRequest) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'assigned_staff_id' => ['required', 'integer', 'exists:users,id'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
