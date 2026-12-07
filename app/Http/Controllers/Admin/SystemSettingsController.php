<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Program;
use App\Models\ServiceCategory;
use App\Models\ServiceType;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    private function ensureAdmin(): void
    {
        abort_unless(
            Auth::user()?->isAdministrator(),
            403,
            'Only the ICT Administrator can manage system settings.',
        );
    }

    public function index(): Response
    {
        $this->ensureAdmin();

        $values = SystemSetting::allValues();

        return Inertia::render('admin/settings/index', [
            'dpmSettings' => [
                'doc_code' => $values['dpm.doc_code'] ?? 'FM-USTP-ICT-001',
                'revision_no' => $values['dpm.revision_no'] ?? '00',
                'effective_date' => $values['dpm.effective_date'] ?? '03.17.25',
                'response_hours' => (int) ($values['sla.response_hours'] ?? 24),
                'work_start_hour' => (int) ($values['sla.work_start_hour'] ?? 8),
                'work_end_hour' => (int) ($values['sla.work_end_hour'] ?? 17),
                'working_days' => SystemSetting::getIntList('sla.working_days', [1, 2, 3, 4, 5]),
                'resolution_hours_urgent' => (int) ($values['sla.resolution_hours_urgent'] ?? 24),
                'resolution_hours_high' => (int) ($values['sla.resolution_hours_high'] ?? 48),
                'resolution_hours_medium' => (int) ($values['sla.resolution_hours_medium'] ?? 72),
                'resolution_hours_low' => (int) ($values['sla.resolution_hours_low'] ?? 120),
                'replacement_threshold_days' => (int) ($values['sla.replacement_threshold_days'] ?? 5),
                'high_virus_keywords' => $values['priority.high_virus_keywords'] ?? '',
                'high_non_operational_keywords' => $values['priority.high_non_operational_keywords'] ?? '',
                'medium_intermittent_keywords' => $values['priority.medium_intermittent_keywords'] ?? '',
                'low_routine_keywords' => $values['priority.low_routine_keywords'] ?? '',
            ],
            'campuses' => Campus::query()
                ->withCount(['users', 'facilities', 'serviceRequests', 'inventoryItems'])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'serviceCategories' => ServiceCategory::query()
                ->withCount('serviceTypes')
                ->with(['serviceTypes' => fn ($q) => $q->withCount('requestServices')->orderBy('service_name')])
                ->orderBy('category_name')
                ->get(),
            'programs' => Program::query()
                ->withCount('studentProfiles')
                ->orderBy('code')
                ->get(),
            'departments' => Department::query()
                ->withCount(['facultyProfiles', 'assetCustodians'])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function updateDpm(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'doc_code' => ['required', 'string', 'max:50'],
            'revision_no' => ['required', 'string', 'max:20'],
            'effective_date' => ['required', 'string', 'max:30'],
            'response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'work_start_hour' => ['required', 'integer', 'min:0', 'max:22'],
            'work_end_hour' => ['required', 'integer', 'min:1', 'max:24', 'gt:work_start_hour'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'min:1', 'max:7'],
            'resolution_hours_urgent' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_high' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_medium' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_low' => ['required', 'integer', 'min:1', 'max:720'],
            'replacement_threshold_days' => ['required', 'integer', 'min:1', 'max:90'],
            'high_virus_keywords' => ['required', 'string', 'max:2000'],
            'high_non_operational_keywords' => ['required', 'string', 'max:2000'],
            'medium_intermittent_keywords' => ['required', 'string', 'max:2000'],
            'low_routine_keywords' => ['required', 'string', 'max:2000'],
        ]);

        $original = SystemSetting::allValues();

        $mapping = [
            'dpm.doc_code' => trim($validated['doc_code']),
            'dpm.revision_no' => trim($validated['revision_no']),
            'dpm.effective_date' => trim($validated['effective_date']),
            'sla.response_hours' => $validated['response_hours'],
            'sla.work_start_hour' => $validated['work_start_hour'],
            'sla.work_end_hour' => $validated['work_end_hour'],
            'sla.working_days' => array_values(array_unique(array_map('intval', $validated['working_days']))),
            'sla.resolution_hours_urgent' => $validated['resolution_hours_urgent'],
            'sla.resolution_hours_high' => $validated['resolution_hours_high'],
            'sla.resolution_hours_medium' => $validated['resolution_hours_medium'],
            'sla.resolution_hours_low' => $validated['resolution_hours_low'],
            'sla.replacement_threshold_days' => $validated['replacement_threshold_days'],
            'priority.high_virus_keywords' => trim($validated['high_virus_keywords']),
            'priority.high_non_operational_keywords' => trim($validated['high_non_operational_keywords']),
            'priority.medium_intermittent_keywords' => trim($validated['medium_intermittent_keywords']),
            'priority.low_routine_keywords' => trim($validated['low_routine_keywords']),
        ];

        DB::transaction(function () use ($mapping): void {
            foreach ($mapping as $key => $value) {
                SystemSetting::setValue($key, $value);
            }
        });

        AuditLog::record(
            'Updated DPM, SLA, and priority classification settings',
            'system_settings',
            null,
            null,
            $original,
            SystemSetting::allValues(),
        );

        return back()->with('status', 'DPM and SLA settings saved.');
    }

    public function storeCampus(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:campuses,code'],
            'name' => ['required', 'string', 'max:100', 'unique:campuses,name'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $campus = DB::transaction(function () use ($validated): Campus {
            $isDefault = (bool) ($validated['is_default'] ?? false);
            $isActive = $isDefault ? true : (bool) ($validated['is_active'] ?? true);

            if ($isDefault) {
                Campus::query()->update(['is_default' => false]);
            }

            return Campus::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ]);
        });

        AuditLog::record("Added campus {$campus->name}", 'campuses', $campus->id);

        return back()->with('status', "Campus {$campus->name} added.");
    }

    public function updateCampus(Request $request, Campus $campus): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('campuses', 'code')->ignore($campus->id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('campuses', 'name')->ignore($campus->id)],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $original = $campus->only(['code', 'name', 'is_active', 'is_default']);
        $isDefault = (bool) ($validated['is_default'] ?? $campus->is_default);
        $isActive = $isDefault ? true : (bool) ($validated['is_active'] ?? $campus->is_active);

        if ($campus->is_default && ! $isDefault) {
            throw ValidationException::withMessages([
                'campus' => 'Assign another campus as default before removing default status from this campus.',
            ]);
        }

        DB::transaction(function () use ($campus, $validated, $isActive, $isDefault): void {
            if ($isDefault) {
                Campus::query()->whereKeyNot($campus->id)->update(['is_default' => false]);
            }

            $campus->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ]);
        });

        AuditLog::record(
            "Updated campus {$campus->name}",
            'campuses',
            $campus->id,
            null,
            $original,
            $campus->fresh()?->only(['code', 'name', 'is_active', 'is_default']),
        );

        return back()->with('status', "Campus {$campus->name} updated.");
    }

    public function destroyCampus(Campus $campus): RedirectResponse
    {
        $this->ensureAdmin();

        if ($campus->is_default) {
            throw ValidationException::withMessages([
                'campus' => 'The default campus cannot be deleted.',
            ]);
        }

        $inUse = $campus->users()->exists()
            || $campus->facilities()->exists()
            || $campus->serviceRequests()->exists()
            || $campus->inventoryItems()->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'campus' => 'This campus has linked users, facilities, requests, or inventory items. Deactivate it instead.',
            ]);
        }

        $name = $campus->name;
        $id = $campus->id;
        $campus->delete();

        AuditLog::record("Deleted campus {$name}", 'campuses', $id);

        return back()->with('status', "Campus {$name} removed.");
    }

    public function storeServiceCategory(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:100', 'unique:service_categories,category_name'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $category = ServiceCategory::create([
            'category_name' => trim($validated['category_name']),
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
        ]);

        AuditLog::record("Created service category {$category->category_name}", 'service_categories', $category->id);

        return back()->with('status', "Service category {$category->category_name} added.");
    }

    public function updateServiceCategory(Request $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:100', Rule::unique('service_categories', 'category_name')->ignore($serviceCategory->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $original = $serviceCategory->only(['category_name', 'description']);
        $serviceCategory->update([
            'category_name' => trim($validated['category_name']),
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
        ]);

        AuditLog::record(
            "Updated service category {$serviceCategory->category_name}",
            'service_categories',
            $serviceCategory->id,
            null,
            $original,
            $serviceCategory->only(['category_name', 'description']),
        );

        return back()->with('status', 'Service category updated.');
    }

    public function destroyServiceCategory(ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->ensureAdmin();

        if ($serviceCategory->serviceTypes()->exists()) {
            throw ValidationException::withMessages([
                'service_category' => 'Remove or reassign the category service types before deleting it.',
            ]);
        }

        $name = $serviceCategory->category_name;
        $id = $serviceCategory->id;
        $serviceCategory->delete();

        AuditLog::record("Deleted service category {$name}", 'service_categories', $id);

        return back()->with('status', "Service category {$name} removed.");
    }

    public function storeServiceType(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'category_id' => ['required', 'exists:service_categories,id'],
            'service_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('service_types', 'service_name')->where('category_id', $request->input('category_id')),
            ],
            'default_action' => ['nullable', 'string', 'max:50'],
        ]);

        $serviceType = ServiceType::create([
            'category_id' => (int) $validated['category_id'],
            'service_name' => trim($validated['service_name']),
            'default_action' => filled($validated['default_action'] ?? null) ? trim((string) $validated['default_action']) : null,
        ]);

        AuditLog::record("Created service type {$serviceType->service_name}", 'service_types', $serviceType->id);

        return back()->with('status', "Service type {$serviceType->service_name} added.");
    }

    public function updateServiceType(Request $request, ServiceType $serviceType): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'category_id' => ['required', 'exists:service_categories,id'],
            'service_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('service_types', 'service_name')
                    ->where('category_id', $request->input('category_id'))
                    ->ignore($serviceType->id),
            ],
            'default_action' => ['nullable', 'string', 'max:50'],
        ]);

        $original = $serviceType->only(['category_id', 'service_name', 'default_action']);
        $serviceType->update([
            'category_id' => (int) $validated['category_id'],
            'service_name' => trim($validated['service_name']),
            'default_action' => filled($validated['default_action'] ?? null) ? trim((string) $validated['default_action']) : null,
        ]);

        AuditLog::record(
            "Updated service type {$serviceType->service_name}",
            'service_types',
            $serviceType->id,
            null,
            $original,
            $serviceType->only(['category_id', 'service_name', 'default_action']),
        );

        return back()->with('status', 'Service type updated.');
    }

    public function destroyServiceType(ServiceType $serviceType): RedirectResponse
    {
        $this->ensureAdmin();

        if ($serviceType->requestServices()->exists()) {
            throw ValidationException::withMessages([
                'service_type' => 'Cannot delete a service type referenced by submitted service requests.',
            ]);
        }

        $name = $serviceType->service_name;
        $id = $serviceType->id;
        $serviceType->delete();

        AuditLog::record("Deleted service type {$name}", 'service_types', $id);

        return back()->with('status', "Service type {$name} removed.");
    }

    public function storeProgram(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100', 'unique:programs,code'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $program = Program::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

        AuditLog::record("Added academic program {$program->code}", 'programs', $program->id);

        return back()->with('status', "Program {$program->code} added.");
    }

    public function updateProgram(Request $request, Program $program): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100', Rule::unique('programs', 'code')->ignore($program->id)],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $original = $program->only(['code', 'name']);
        $program->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

        AuditLog::record("Updated academic program {$program->code}", 'programs', $program->id, null, $original, $program->only(['code', 'name']));

        return back()->with('status', 'Program updated.');
    }

    public function destroyProgram(Program $program): RedirectResponse
    {
        $this->ensureAdmin();

        if ($program->studentProfiles()->exists()) {
            throw ValidationException::withMessages([
                'program' => 'Cannot delete a program assigned to existing student profiles.',
            ]);
        }

        $code = $program->code;
        $id = $program->id;
        $program->delete();

        AuditLog::record("Deleted academic program {$code}", 'programs', $id);

        return back()->with('status', "Program {$code} removed.");
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:departments,name'],
        ]);

        $department = Department::create([
            'name' => trim($validated['name']),
        ]);

        AuditLog::record("Added department {$department->name}", 'departments', $department->id);

        return back()->with('status', "Department {$department->name} added.");
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department->id)],
        ]);

        $original = $department->only(['name']);
        $department->update([
            'name' => trim($validated['name']),
        ]);

        AuditLog::record("Updated department {$department->name}", 'departments', $department->id, null, $original, $department->only(['name']));

        return back()->with('status', 'Department updated.');
    }

    public function destroyDepartment(Department $department): RedirectResponse
    {
        $this->ensureAdmin();

        if ($department->facultyProfiles()->exists() || $department->assetCustodians()->exists()) {
            throw ValidationException::withMessages([
                'department' => 'Cannot delete a department assigned to existing personnel or asset custodians.',
            ]);
        }

        $name = $department->name;
        $id = $department->id;
        $department->delete();

        AuditLog::record("Deleted department {$name}", 'departments', $id);

        return back()->with('status', "Department {$name} removed.");
    }
}
