<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Program;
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

        return Inertia::render('admin/settings/index', [
            'campuses' => Campus::query()
                ->withCount(['users', 'facilities', 'inventoryItems'])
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
            || $campus->inventoryItems()->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'campus' => 'This campus has linked users, facilities, or inventory items. Deactivate it instead.',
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
}
