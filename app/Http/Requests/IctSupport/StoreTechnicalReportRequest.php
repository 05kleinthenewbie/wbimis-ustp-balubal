<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use App\Models\TechnicalReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTechnicalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var JobRequest|null $jobRequest */
        $jobRequest = $this->route('jobRequest');

        return $jobRequest !== null
            && ($this->user()?->can('create', [TechnicalReport::class, $jobRequest]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'service_dates' => ['nullable', 'string', 'max:150'],
            'diagnostic_summary' => ['required', 'string', 'min:5', 'max:4000'],
            'work_performed' => ['nullable', 'string', 'max:4000'],
            'parts_used' => ['nullable', 'string', 'max:1000'],
            'equipment_condition' => ['nullable', 'string', Rule::in(['working', 'defective', 'under_repair'])],
            'recommendation' => ['required', 'string', 'min:5', 'max:2000'],
            'repair_outcome' => ['required', 'string', Rule::in(TechnicalReport::OUTCOMES)],
            'previous_report_id' => ['nullable', 'integer', 'exists:technical_reports,id'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,txt,log', 'max:5120'],
        ];
    }
}
