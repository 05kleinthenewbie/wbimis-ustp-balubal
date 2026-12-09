<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EvaluatePriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobRequest|null $jobRequest */
        $jobRequest = $this->route('jobRequest');

        return $jobRequest !== null
            && ($this->user()?->can('evaluatePriority', $jobRequest) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'priority_level' => ['required', 'string', Rule::in(JobRequest::PRIORITIES)],
            'priority_basis' => ['required', 'string', 'min:3', 'max:255'],
            'is_urgent' => ['sometimes', 'boolean'],
            'affects_entire_department' => ['sometimes', 'boolean'],
            'out_of_commission_since' => ['nullable', 'date'],
            'estimated_downtime_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }
}
