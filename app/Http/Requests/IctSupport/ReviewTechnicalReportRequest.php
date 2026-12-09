<?php

namespace App\Http\Requests\IctSupport;

use App\Models\TechnicalReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewTechnicalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var TechnicalReport|null $report */
        $report = $this->route('technicalReport');

        return $report !== null
            && ($this->user()?->can('approve', $report) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'approval_status' => ['required', 'string', Rule::in([
                TechnicalReport::APPROVAL_APPROVED,
                TechnicalReport::APPROVAL_REVISION_REQUESTED,
                TechnicalReport::APPROVAL_REJECTED,
            ])],
            'approver_remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
