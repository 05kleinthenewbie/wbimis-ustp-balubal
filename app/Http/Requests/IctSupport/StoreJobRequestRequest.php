<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', JobRequest::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'requester_contact' => ['nullable', 'string', 'max:50'],
            'request_channel' => ['nullable', 'string', Rule::in(JobRequest::CHANNELS)],
            'location' => ['nullable', 'string', 'max:255'],
            'problem_description' => ['required', 'string', 'min:5', 'max:4000'],
            'affects_entire_department' => ['sometimes', 'boolean'],
            'is_urgent' => ['sometimes', 'boolean'],
            'remote_support_requested' => ['sometimes', 'boolean'],
            'remote_support_permitted' => ['sometimes', 'boolean'],
            'services' => ['required', 'array', 'min:1'],
            'services.*.service_type_id' => ['required', 'integer', Rule::exists('ict_service_types', 'id')->where('is_active', true)],
            'services.*.action_requested' => ['nullable', 'string', 'max:60'],
            'services.*.quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'services.*.other_specification' => ['nullable', 'string', 'max:255'],
            'items' => ['nullable', 'array'],
            'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.reported_issue' => ['nullable', 'string', 'max:500'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,txt,log', 'max:5120'],
        ];
    }
}
