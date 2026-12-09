<?php

namespace App\Http\Requests\IctSupport;

use App\Models\JobRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEquipmentConditionRequest extends FormRequest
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
            'condition' => ['required', 'string', Rule::in(['working', 'defective', 'under_repair'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
