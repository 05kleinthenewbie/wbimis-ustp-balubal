<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use Illuminate\Foundation\Http\FormRequest;

class VerifyFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobRequest|null $jobRequest */
        $jobRequest = $this->route('jobRequest');

        return $jobRequest !== null
            && ($this->user()?->can('verifyAndRate', $jobRequest) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'requester_verified' => ['required', 'boolean'],
            'rating' => ['required_if:requester_verified,true', 'nullable', 'integer', 'min:1', 'max:5'],
            'feedback_comment' => ['nullable', 'string', 'max:1000'],
            'verification_remarks' => ['required_if:requester_verified,false', 'nullable', 'string', 'max:1000'],
        ];
    }
}
