<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\IctServiceCategory;
use App\Models\IctServiceType;
use App\Models\JobRequest;
use App\Models\Program;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

        /** @var User|null $admin */
        $admin = Auth::user();
        $activeCampusId = $admin?->resolvedCampusId();
        $values = SystemSetting::allValues();

        return Inertia::render('admin/settings/index', [
            'campuses' => Campus::query()
                ->withCount(['users', 'facilities', 'inventoryItems', 'jobRequests'])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'programs' => Program::query()
                ->withCount('studentProfiles')
                ->orderBy('code')
                ->get(),
            'departments' => Department::query()
                ->withCount(['facultyProfiles', 'assetCustodians'])
                ->orderBy('name')
                ->get(),
            'activeCampus' => $activeCampusId !== null
                ? Campus::query()->whereKey($activeCampusId)->first(['id', 'code', 'name'])
                : null,
            'ictSettings' => [
                'dpm' => SystemSetting::dpmFormMetadata(),
                'sla' => SystemSetting::slaReference(),
                'priority' => [
                    'high_virus_keywords' => (string) ($values['priority.high_virus_keywords'] ?? ''),
                    'high_non_operational_keywords' => (string) ($values['priority.high_non_operational_keywords'] ?? ''),
                    'medium_intermittent_keywords' => (string) ($values['priority.medium_intermittent_keywords'] ?? ''),
                    'low_routine_keywords' => (string) ($values['priority.low_routine_keywords'] ?? ''),
                ],
                'campusOverrides' => $activeCampusId !== null
                    ? SystemSetting::campusSlaOverrides($activeCampusId)
                    : null,
            ],
            'serviceCategories' => IctServiceCategory::query()
                ->with([
                    'serviceTypes' => fn ($query) => $query
                        ->withCount('jobRequestServices')
                        ->orderBy('sort_order')
                        ->orderBy('name'),
                ])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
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
            || $campus->inventoryItems()->exists()
            || JobRequest::query()->where('campus_id', $campus->id)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'campus' => 'This campus has linked users, facilities, inventory items, or job requests. Deactivate it instead.',
            ]);
        }

        $name = $campus->name;
        $id = $campus->id;
        $campus->delete();

        AuditLog::record("Deleted campus {$name}", 'campuses', $id);

        return back()->with('status', "Campus {$name} removed.");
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

    public function updateIctSupport(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'doc_code' => ['required', 'string', 'max:50'],
            'revision_no' => ['required', 'string', 'max:20'],
            'effective_date' => ['required', 'string', 'max:20'],
            'form_number_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'response_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'work_start_hour' => ['required', 'integer', 'min:0', 'max:22'],
            'work_end_hour' => ['required', 'integer', 'min:1', 'max:24', 'gt:work_start_hour'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'min:1', 'max:7'],
            'holidays' => ['nullable', 'array', 'max:365'],
            'holidays.*' => ['date_format:Y-m-d'],
            'resolution_hours_urgent' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_high' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_medium' => ['required', 'integer', 'min:1', 'max:720'],
            'resolution_hours_low' => ['required', 'integer', 'min:1', 'max:720'],
            'replacement_threshold_days' => ['required', 'integer', 'min:1', 'max:60'],
            'high_virus_keywords' => ['nullable', 'string', 'max:2000'],
            'high_non_operational_keywords' => ['nullable', 'string', 'max:2000'],
            'medium_intermittent_keywords' => ['nullable', 'string', 'max:2000'],
            'low_routine_keywords' => ['nullable', 'string', 'max:2000'],
            'campus_override_enabled' => ['sometimes', 'boolean'],
            'campus_response_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
            'campus_work_start_hour' => ['nullable', 'integer', 'min:0', 'max:22'],
            'campus_work_end_hour' => ['nullable', 'integer', 'min:1', 'max:24'],
            'campus_working_days' => ['nullable', 'array'],
            'campus_working_days.*' => ['integer', 'min:1', 'max:7'],
            'campus_holidays' => ['nullable', 'array', 'max:365'],
            'campus_holidays.*' => ['date_format:Y-m-d'],
        ]);

        if (! empty($validated['campus_override_enabled'])) {
            $campusStart = $validated['campus_work_start_hour'] ?? null;
            $campusEnd = $validated['campus_work_end_hour'] ?? null;
            if (($campusStart !== null) xor ($campusEnd !== null)) {
                throw ValidationException::withMessages([
                    'campus_work_end_hour' => 'Provide both start and end working hours for a campus schedule override.',
                ]);
            }
            if ($campusStart !== null && $campusEnd !== null && (int) $campusEnd <= (int) $campusStart) {
                throw ValidationException::withMessages([
                    'campus_work_end_hour' => 'Campus work end hour must be greater than campus work start hour.',
                ]);
            }
        }

        $workingDays = array_values(array_unique(array_map('intval', $validated['working_days'])));
        sort($workingDays);

        $holidays = array_values(array_unique(array_map('strval', $validated['holidays'] ?? [])));
        sort($holidays);

        /** @var User|null $admin */
        $admin = Auth::user();
        $activeCampusId = $admin?->resolvedCampusId();

        DB::transaction(function () use ($validated, $workingDays, $holidays, $activeCampusId): void {
            SystemSetting::setValue('dpm.doc_code', trim($validated['doc_code']));
            SystemSetting::setValue('dpm.revision_no', trim($validated['revision_no']));
            SystemSetting::setValue('dpm.effective_date', trim($validated['effective_date']));
            SystemSetting::setValue('dpm.form_number_prefix', strtoupper(trim($validated['form_number_prefix'])));

            SystemSetting::setValue('sla.response_hours', (int) $validated['response_hours']);
            SystemSetting::setValue('sla.work_start_hour', (int) $validated['work_start_hour']);
            SystemSetting::setValue('sla.work_end_hour', (int) $validated['work_end_hour']);
            SystemSetting::setValue('sla.working_days', $workingDays);
            SystemSetting::setValue('sla.holidays', $holidays);
            SystemSetting::setValue('sla.resolution_hours_urgent', (int) $validated['resolution_hours_urgent']);
            SystemSetting::setValue('sla.resolution_hours_high', (int) $validated['resolution_hours_high']);
            SystemSetting::setValue('sla.resolution_hours_medium', (int) $validated['resolution_hours_medium']);
            SystemSetting::setValue('sla.resolution_hours_low', (int) $validated['resolution_hours_low']);
            SystemSetting::setValue('sla.replacement_threshold_days', (int) $validated['replacement_threshold_days']);

            SystemSetting::setValue('priority.high_virus_keywords', trim((string) ($validated['high_virus_keywords'] ?? '')));
            SystemSetting::setValue('priority.high_non_operational_keywords', trim((string) ($validated['high_non_operational_keywords'] ?? '')));
            SystemSetting::setValue('priority.medium_intermittent_keywords', trim((string) ($validated['medium_intermittent_keywords'] ?? '')));
            SystemSetting::setValue('priority.low_routine_keywords', trim((string) ($validated['low_routine_keywords'] ?? '')));

            if ($activeCampusId !== null) {
                $prefix = "campus.{$activeCampusId}.sla.";
                $keys = ['response_hours', 'work_start_hour', 'work_end_hour', 'working_days', 'holidays'];

                if (! empty($validated['campus_override_enabled'])) {
                    if (filled($validated['campus_response_hours'] ?? null)) {
                        SystemSetting::setValue($prefix.'response_hours', (int) $validated['campus_response_hours']);
                    } else {
                        SystemSetting::deleteKey($prefix.'response_hours');
                    }

                    if (filled($validated['campus_work_start_hour'] ?? null) && filled($validated['campus_work_end_hour'] ?? null)) {
                        SystemSetting::setValue($prefix.'work_start_hour', (int) $validated['campus_work_start_hour']);
                        SystemSetting::setValue($prefix.'work_end_hour', (int) $validated['campus_work_end_hour']);
                    } else {
                        SystemSetting::deleteKey($prefix.'work_start_hour');
                        SystemSetting::deleteKey($prefix.'work_end_hour');
                    }

                    $campusDays = array_values(array_unique(array_map('intval', $validated['campus_working_days'] ?? [])));
                    sort($campusDays);
                    if ($campusDays !== []) {
                        SystemSetting::setValue($prefix.'working_days', $campusDays);
                    } else {
                        SystemSetting::deleteKey($prefix.'working_days');
                    }

                    $campusHolidays = array_values(array_unique(array_map('strval', $validated['campus_holidays'] ?? [])));
                    sort($campusHolidays);
                    if ($campusHolidays !== []) {
                        SystemSetting::setValue($prefix.'holidays', $campusHolidays);
                    } else {
                        SystemSetting::deleteKey($prefix.'holidays');
                    }
                } else {
                    foreach ($keys as $key) {
                        SystemSetting::deleteKey($prefix.$key);
                    }
                }
            }
        });

        AuditLog::record(
            'Updated ICT Support DPM, SLA, and priority settings',
            'system_settings',
            null,
            null,
            null,
            [
                'doc_code' => trim($validated['doc_code']),
                'response_hours' => (int) $validated['response_hours'],
                'campus_id' => $activeCampusId,
                'holidays_count' => count($holidays),
            ],
        );

        return back()->with('status', 'ICT Support & SLA configuration saved.');
    }

    public function storeServiceCategory(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:ict_service_categories,name'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'service-category';
        $slug = $baseSlug;
        $suffix = 2;
        while (IctServiceCategory::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        $category = IctServiceCategory::create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
            'sort_order' => (int) ($validated['sort_order'] ?? ((int) IctServiceCategory::max('sort_order') + 1)),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLog::record("Added ICT service category {$category->name}", 'ict_service_categories', $category->id);

        return back()->with('status', "Service category {$category->name} added.");
    }

    public function updateServiceCategory(Request $request, IctServiceCategory $category): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('ict_service_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $original = $category->only(['name', 'description', 'sort_order', 'is_active']);
        $category->update([
            'name' => trim($validated['name']),
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
            'sort_order' => (int) ($validated['sort_order'] ?? $category->sort_order),
            'is_active' => (bool) ($validated['is_active'] ?? $category->is_active),
        ]);

        AuditLog::record(
            "Updated ICT service category {$category->name}",
            'ict_service_categories',
            $category->id,
            null,
            $original,
            $category->only(['name', 'description', 'sort_order', 'is_active']),
        );

        return back()->with('status', "Service category {$category->name} updated.");
    }

    public function destroyServiceCategory(IctServiceCategory $category): RedirectResponse
    {
        $this->ensureAdmin();

        if ($category->serviceTypes()->exists()) {
            throw ValidationException::withMessages([
                'service_catalog' => 'Remove or deactivate the service types inside this category before deleting it.',
            ]);
        }

        $name = $category->name;
        $id = $category->id;
        $category->delete();

        AuditLog::record("Deleted ICT service category {$name}", 'ict_service_categories', $id);

        return back()->with('status', "Service category {$name} removed.");
    }

    public function storeServiceType(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:ict_service_categories,id'],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('ict_service_types', 'name')->where(fn ($q) => $q->where('category_id', $request->integer('category_id'))),
            ],
            'default_action' => ['nullable', 'string', 'max:60'],
            'requires_repair_report' => ['sometimes', 'boolean'],
            'student_eligible' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $type = IctServiceType::create([
            'category_id' => (int) $validated['category_id'],
            'name' => trim($validated['name']),
            'default_action' => filled($validated['default_action'] ?? null) ? trim((string) $validated['default_action']) : null,
            'requires_repair_report' => (bool) ($validated['requires_repair_report'] ?? false),
            'student_eligible' => (bool) ($validated['student_eligible'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? ((int) IctServiceType::where('category_id', $validated['category_id'])->max('sort_order') + 1)),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        AuditLog::record("Added ICT service type {$type->name}", 'ict_service_types', $type->id);

        return back()->with('status', "Service type {$type->name} added.");
    }

    public function updateServiceType(Request $request, IctServiceType $serviceType): RedirectResponse
    {
        $this->ensureAdmin();

        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : $serviceType->category_id;

        $validated = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:ict_service_categories,id'],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('ict_service_types', 'name')
                    ->where(fn ($q) => $q->where('category_id', $categoryId))
                    ->ignore($serviceType->id),
            ],
            'default_action' => ['nullable', 'string', 'max:60'],
            'requires_repair_report' => ['sometimes', 'boolean'],
            'student_eligible' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $original = $serviceType->only(['category_id', 'name', 'default_action', 'requires_repair_report', 'student_eligible', 'sort_order', 'is_active']);
        $serviceType->update([
            'category_id' => $categoryId,
            'name' => trim($validated['name']),
            'default_action' => filled($validated['default_action'] ?? null) ? trim((string) $validated['default_action']) : null,
            'requires_repair_report' => (bool) ($validated['requires_repair_report'] ?? $serviceType->requires_repair_report),
            'student_eligible' => (bool) ($validated['student_eligible'] ?? $serviceType->student_eligible),
            'sort_order' => (int) ($validated['sort_order'] ?? $serviceType->sort_order),
            'is_active' => (bool) ($validated['is_active'] ?? $serviceType->is_active),
        ]);

        AuditLog::record(
            "Updated ICT service type {$serviceType->name}",
            'ict_service_types',
            $serviceType->id,
            null,
            $original,
            $serviceType->only(['category_id', 'name', 'default_action', 'requires_repair_report', 'student_eligible', 'sort_order', 'is_active']),
        );

        return back()->with('status', "Service type {$serviceType->name} updated.");
    }

    public function destroyServiceType(IctServiceType $serviceType): RedirectResponse
    {
        $this->ensureAdmin();

        if ($serviceType->jobRequestServices()->exists()) {
            throw ValidationException::withMessages([
                'service_catalog' => 'This service type has historical job request records. Deactivate it instead to preserve records.',
            ]);
        }

        $name = $serviceType->name;
        $id = $serviceType->id;
        $serviceType->delete();

        AuditLog::record("Deleted ICT service type {$name}", 'ict_service_types', $id);

        return back()->with('status', "Service type {$name} removed.");
    }
}
