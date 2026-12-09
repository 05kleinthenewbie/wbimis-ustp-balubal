<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use App\Models\JobRequestLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LogTechnicalServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobRequest|null $jobRequest */
        $jobRequest = $this->route('jobRequest');

        return $jobRequest !== null
            && ($this->user()?->can('workOnService', $jobRequest) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'service_performed_at' => ['nullable', 'date'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'staff_findings' => ['required', 'string', 'min:3', 'max:4000'],
            'troubleshooting_steps' => ['nullable', 'string', 'max:2000'],
            'actions_taken' => ['nullable', 'string', 'max:2000'],
            'parts_used' => ['nullable', 'string', 'max:1000'],
            'inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'condition_before' => ['nullable', 'string', Rule::in(['working', 'defective', 'under_repair'])],
            'condition_after' => ['nullable', 'string', Rule::in(['working', 'defective', 'under_repair'])],
            'service_outcome' => ['nullable', 'string', Rule::in(JobRequestLog::SERVICE_OUTCOMES)],
            'recommendation' => ['nullable', 'string', 'max:2000'],
            'remote_tool_used' => ['nullable', 'string', 'max:100'],
            'out_of_commission_since' => ['nullable', 'date'],
            'estimated_downtime_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'mark_completed' => ['sometimes', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,txt,log', 'max:5120'],
        ];
    }
}
