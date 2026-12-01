import { Head, router, useForm } from '@inertiajs/react';
import {
    Building2,
    Check,
    FileCog,
    GraduationCap,
    Layers,
    Pencil,
    Plus,
    Settings,
    Star,
    Trash2,
    X,
} from 'lucide-react';
import { useState } from 'react';
import FormErrorSummary from '@/components/form-error-summary';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

type DpmSettings = {
    doc_code: string;
    revision_no: string;
    effective_date: string;
    response_hours: number;
    work_start_hour: number;
    work_end_hour: number;
    working_days: number[];
    resolution_hours_urgent: number;
    resolution_hours_high: number;
    resolution_hours_medium: number;
    resolution_hours_low: number;
    replacement_threshold_days: number;
    high_virus_keywords: string;
    high_non_operational_keywords: string;
    medium_intermittent_keywords: string;
    low_routine_keywords: string;
};

type CampusItem = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    is_default: boolean;
    users_count: number;
    facilities_count: number;
    service_requests_count: number;
    inventory_items_count: number;
};

type ServiceTypeItem = {
    id: number;
    category_id: number;
    service_name: string;
    default_action: string | null;
    request_services_count: number;
};

type ServiceCategoryItem = {
    id: number;
    category_name: string;
    description: string | null;
    service_types_count: number;
    service_types: ServiceTypeItem[];
};

type ProgramItem = {
    id: number;
    code: string;
    name: string;
    student_profiles_count: number;
};

type DepartmentItem = {
    id: number;
    name: string;
    faculty_profiles_count: number;
    asset_custodians_count: number;
};

type Props = {
    dpmSettings: DpmSettings;
    campuses: CampusItem[];
    serviceCategories: ServiceCategoryItem[];
    programs: ProgramItem[];
    departments: DepartmentItem[];
};

type TabKey = 'dpm' | 'campuses' | 'catalog' | 'academics';

const DAYS = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

export default function AdminSystemSettings({
    dpmSettings,
    campuses,
    serviceCategories,
    programs,
    departments,
}: Props) {
    const [tab, setTab] = useState<TabKey>('dpm');
    const [actionError, setActionError] = useState<string | null>(null);

    const dpmForm = useForm<DpmSettings>({
        ...dpmSettings,
    });

    const newCampusForm = useForm({
        code: '',
        name: '',
        is_active: true,
        is_default: false,
    });

    const [editingCampusId, setEditingCampusId] = useState<number | null>(null);
    const editCampusForm = useForm({
        code: '',
        name: '',
        is_active: true,
        is_default: false,
    });

    const newCategoryForm = useForm({
        category_name: '',
        description: '',
    });
    const [editingCategoryId, setEditingCategoryId] = useState<number | null>(
        null,
    );
    const editCategoryForm = useForm({
        category_name: '',
        description: '',
    });

    const newTypeForm = useForm({
        category_id: serviceCategories[0]
            ? String(serviceCategories[0].id)
            : '',
        service_name: '',
        default_action: '',
    });
    const [editingTypeId, setEditingTypeId] = useState<number | null>(null);
    const editTypeForm = useForm({
        category_id: '',
        service_name: '',
        default_action: '',
    });

    const newProgramForm = useForm({ code: '', name: '' });
    const [editingProgramId, setEditingProgramId] = useState<number | null>(
        null,
    );
    const editProgramForm = useForm({ code: '', name: '' });

    const newDepartmentForm = useForm({ name: '' });
    const [editingDepartmentId, setEditingDepartmentId] = useState<
        number | null
    >(null);
    const editDepartmentForm = useForm({ name: '' });

    function toggleWorkingDay(day: number) {
        const exists = dpmForm.data.working_days.includes(day);
        const updated = exists
            ? dpmForm.data.working_days.filter((item) => item !== day)
            : [...dpmForm.data.working_days, day].sort((a, b) => a - b);
        dpmForm.setData('working_days', updated);
    }

    function submitDpm(e: React.FormEvent) {
        e.preventDefault();
        setActionError(null);
        dpmForm.put('/admin/settings/dpm', { preserveScroll: true });
    }

    function handleDelete(url: string) {
        setActionError(null);
        router.delete(url, {
            preserveScroll: true,
            onError: (errors) => {
                const first = Object.values(errors)[0];

                if (typeof first === 'string') {
                    setActionError(first);
                }
            },
        });
    }

    const tabs: { key: TabKey; label: string; icon: typeof FileCog }[] = [
        { key: 'dpm', label: 'DPM & SLA Rules', icon: FileCog },
        {
            key: 'campuses',
            label: `Campuses (${campuses.length})`,
            icon: Building2,
        },
        {
            key: 'catalog',
            label: `Service Catalog (${serviceCategories.length})`,
            icon: Layers,
        },
        {
            key: 'academics',
            label: `Programs & Departments (${programs.length + departments.length})`,
            icon: GraduationCap,
        },
    ];

    return (
        <>
            <Head title="DPM & Catalog Settings" />

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 p-4 text-slate-800 md:p-6 lg:p-8">
                <PageHeader
                    title="DPM & Catalog Settings"
                    description="Configure DPM-USTP-ICT-001 metadata, SLA working hours, priority rules, USTP campuses, and service catalog lookups."
                    icon={Settings}
                />

                <div className="flex flex-wrap gap-2">
                    {tabs.map(({ key, label, icon: Icon }) => (
                        <Button
                            key={key}
                            type="button"
                            variant={tab === key ? 'default' : 'outline'}
                            onClick={() => {
                                setActionError(null);
                                setTab(key);
                            }}
                            className={
                                tab === key
                                    ? 'bg-ustp-navy text-white hover:bg-ustp-navy-dark'
                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'
                            }
                        >
                            <Icon className="size-4" />
                            {label}
                        </Button>
                    ))}
                </div>

                {actionError && (
                    <div
                        role="alert"
                        className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700"
                    >
                        {actionError}
                    </div>
                )}

                {tab === 'dpm' && (
                    <form onSubmit={submitDpm} className="space-y-6">
                        <FormErrorSummary errors={dpmForm.errors} />

                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Document Control Metadata (FM-USTP-ICT-001)
                            </h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Printed dynamically on every official ICT Job
                                Request Form.
                            </p>

                            <div className="mt-4 grid gap-4 md:grid-cols-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="doc_code">
                                        Document Code No.
                                    </Label>
                                    <Input
                                        id="doc_code"
                                        value={dpmForm.data.doc_code}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'doc_code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="revision_no">
                                        Revision No.
                                    </Label>
                                    <Input
                                        id="revision_no"
                                        value={dpmForm.data.revision_no}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'revision_no',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="effective_date">
                                        Effective Date
                                    </Label>
                                    <Input
                                        id="effective_date"
                                        value={dpmForm.data.effective_date}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'effective_date',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </section>

                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                SLA Working Schedule &amp; Targets
                            </h2>

                            <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="response_hours">
                                        Initial Response (Working Hrs)
                                    </Label>
                                    <Input
                                        id="response_hours"
                                        type="number"
                                        min={1}
                                        value={dpmForm.data.response_hours}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'response_hours',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="work_start_hour">
                                        Workday Start Hour (0-23)
                                    </Label>
                                    <Input
                                        id="work_start_hour"
                                        type="number"
                                        min={0}
                                        max={22}
                                        value={dpmForm.data.work_start_hour}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'work_start_hour',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="work_end_hour">
                                        Workday End Hour (1-24)
                                    </Label>
                                    <Input
                                        id="work_end_hour"
                                        type="number"
                                        min={1}
                                        max={24}
                                        value={dpmForm.data.work_end_hour}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'work_end_hour',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="replacement_threshold_days">
                                        Replacement Threshold (Days)
                                    </Label>
                                    <Input
                                        id="replacement_threshold_days"
                                        type="number"
                                        min={1}
                                        value={
                                            dpmForm.data
                                                .replacement_threshold_days
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'replacement_threshold_days',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                            </div>

                            <div className="mt-4">
                                <Label>Working Days</Label>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {DAYS.map((day) => {
                                        const active =
                                            dpmForm.data.working_days.includes(
                                                day.value,
                                            );

                                        return (
                                            <Button
                                                key={day.value}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    toggleWorkingDay(day.value)
                                                }
                                                className={
                                                    active
                                                        ? 'bg-ustp-navy text-white'
                                                        : 'bg-white text-slate-700'
                                                }
                                            >
                                                {day.label}
                                            </Button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="resolution_hours_urgent">
                                        Urgent Resolution (Hrs)
                                    </Label>
                                    <Input
                                        id="resolution_hours_urgent"
                                        type="number"
                                        min={1}
                                        value={
                                            dpmForm.data.resolution_hours_urgent
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'resolution_hours_urgent',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="resolution_hours_high">
                                        High Resolution (Hrs)
                                    </Label>
                                    <Input
                                        id="resolution_hours_high"
                                        type="number"
                                        min={1}
                                        value={
                                            dpmForm.data.resolution_hours_high
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'resolution_hours_high',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="resolution_hours_medium">
                                        Medium Resolution (Hrs)
                                    </Label>
                                    <Input
                                        id="resolution_hours_medium"
                                        type="number"
                                        min={1}
                                        value={
                                            dpmForm.data.resolution_hours_medium
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'resolution_hours_medium',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="resolution_hours_low">
                                        Low Resolution (Hrs)
                                    </Label>
                                    <Input
                                        id="resolution_hours_low"
                                        type="number"
                                        min={1}
                                        value={
                                            dpmForm.data.resolution_hours_low
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'resolution_hours_low',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </section>

                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Priority Auto-Classification Keywords
                            </h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Comma-separated keywords used when scoring
                                submitted service requests.
                            </p>

                            <div className="mt-4 grid gap-4 md:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="high_virus_keywords">
                                        High: Virus &amp; Security Keywords
                                    </Label>
                                    <Textarea
                                        id="high_virus_keywords"
                                        rows={2}
                                        value={dpmForm.data.high_virus_keywords}
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'high_virus_keywords',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="high_non_operational_keywords">
                                        High: Non-Operational Equipment Keywords
                                    </Label>
                                    <Textarea
                                        id="high_non_operational_keywords"
                                        rows={2}
                                        value={
                                            dpmForm.data
                                                .high_non_operational_keywords
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'high_non_operational_keywords',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="medium_intermittent_keywords">
                                        Medium: Intermittent Issue Keywords
                                    </Label>
                                    <Textarea
                                        id="medium_intermittent_keywords"
                                        rows={2}
                                        value={
                                            dpmForm.data
                                                .medium_intermittent_keywords
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'medium_intermittent_keywords',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="low_routine_keywords">
                                        Low: Routine / Inquiry Keywords
                                    </Label>
                                    <Textarea
                                        id="low_routine_keywords"
                                        rows={2}
                                        value={
                                            dpmForm.data.low_routine_keywords
                                        }
                                        onChange={(e) =>
                                            dpmForm.setData(
                                                'low_routine_keywords',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>

                            <div className="mt-5 flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={dpmForm.processing}
                                    className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    Save DPM &amp; SLA Settings
                                </Button>
                            </div>
                        </section>
                    </form>
                )}

                {tab === 'campuses' && (
                    <div className="space-y-6">
                        <FormErrorSummary
                            errors={{
                                ...newCampusForm.errors,
                                ...editCampusForm.errors,
                            }}
                        />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                setActionError(null);
                                newCampusForm.post('/admin/settings/campuses', {
                                    preserveScroll: true,
                                    onSuccess: () => newCampusForm.reset(),
                                });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6"
                        >
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Add Campus
                            </h2>
                            <div className="mt-4 grid gap-4 md:grid-cols-4">
                                <Input
                                    placeholder="Code (e.g. BALUBAL)"
                                    value={newCampusForm.data.code}
                                    onChange={(e) =>
                                        newCampusForm.setData(
                                            'code',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <Input
                                    placeholder="Campus Name"
                                    value={newCampusForm.data.name}
                                    onChange={(e) =>
                                        newCampusForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <label className="flex items-center gap-2 text-xs text-slate-700">
                                    <input
                                        type="checkbox"
                                        checked={newCampusForm.data.is_default}
                                        onChange={(e) =>
                                            newCampusForm.setData(
                                                'is_default',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    Set as default campus
                                </label>
                                <Button
                                    type="submit"
                                    disabled={newCampusForm.processing}
                                    className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    <Plus className="size-4" />
                                    Add Campus
                                </Button>
                            </div>
                        </form>

                        <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <div className="divide-y divide-slate-200">
                                {campuses.map((campus) => {
                                    const linkedCount =
                                        campus.users_count +
                                        campus.facilities_count +
                                        campus.service_requests_count +
                                        campus.inventory_items_count;
                                    const isEditing =
                                        editingCampusId === campus.id;

                                    return (
                                        <div
                                            key={campus.id}
                                            className="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                                        >
                                            {isEditing ? (
                                                <form
                                                    onSubmit={(e) => {
                                                        e.preventDefault();
                                                        editCampusForm.put(
                                                            `/admin/settings/campuses/${campus.id}`,
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess: () =>
                                                                    setEditingCampusId(
                                                                        null,
                                                                    ),
                                                            },
                                                        );
                                                    }}
                                                    className="flex flex-1 flex-wrap items-center gap-2"
                                                >
                                                    <Input
                                                        className="w-36"
                                                        value={
                                                            editCampusForm.data
                                                                .code
                                                        }
                                                        onChange={(e) =>
                                                            editCampusForm.setData(
                                                                'code',
                                                                e.target.value,
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <Input
                                                        className="w-56"
                                                        value={
                                                            editCampusForm.data
                                                                .name
                                                        }
                                                        onChange={(e) =>
                                                            editCampusForm.setData(
                                                                'name',
                                                                e.target.value,
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <label className="flex items-center gap-1.5 text-xs">
                                                        <input
                                                            type="checkbox"
                                                            checked={
                                                                editCampusForm
                                                                    .data
                                                                    .is_active
                                                            }
                                                            onChange={(e) =>
                                                                editCampusForm.setData(
                                                                    'is_active',
                                                                    e.target
                                                                        .checked,
                                                                )
                                                            }
                                                        />
                                                        Active
                                                    </label>
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                    >
                                                        <Check className="size-3.5" />
                                                        Save
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            setEditingCampusId(
                                                                null,
                                                            )
                                                        }
                                                    >
                                                        <X className="size-3.5" />
                                                    </Button>
                                                </form>
                                            ) : (
                                                <>
                                                    <div>
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-mono text-xs font-semibold text-slate-600">
                                                                {campus.code}
                                                            </span>
                                                            <span className="text-sm font-medium text-slate-800">
                                                                {campus.name}
                                                            </span>
                                                            {campus.is_default && (
                                                                <Badge className="bg-ustp-gold text-ustp-navy">
                                                                    Default
                                                                </Badge>
                                                            )}
                                                            {!campus.is_active && (
                                                                <Badge variant="outline">
                                                                    Inactive
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        <p className="mt-0.5 text-xs text-slate-400">
                                                            {linkedCount} linked
                                                            record(s)
                                                        </p>
                                                    </div>

                                                    <div className="flex items-center gap-2">
                                                        {!campus.is_default && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    router.put(
                                                                        `/admin/settings/campuses/${campus.id}`,
                                                                        {
                                                                            code: campus.code,
                                                                            name: campus.name,
                                                                            is_active: true,
                                                                            is_default: true,
                                                                        },
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Star className="size-3.5" />
                                                                Set Default
                                                            </Button>
                                                        )}
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => {
                                                                setEditingCampusId(
                                                                    campus.id,
                                                                );
                                                                editCampusForm.setData(
                                                                    {
                                                                        code: campus.code,
                                                                        name: campus.name,
                                                                        is_active:
                                                                            campus.is_active,
                                                                        is_default:
                                                                            campus.is_default,
                                                                    },
                                                                );
                                                            }}
                                                        >
                                                            <Pencil className="size-3.5" />
                                                        </Button>
                                                        {!campus.is_default && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="text-red-600 hover:bg-red-50"
                                                                onClick={() =>
                                                                    handleDelete(
                                                                        `/admin/settings/campuses/${campus.id}`,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    </div>
                )}

                {tab === 'catalog' && (
                    <div className="space-y-6">
                        <FormErrorSummary
                            errors={{
                                ...newCategoryForm.errors,
                                ...editCategoryForm.errors,
                                ...newTypeForm.errors,
                                ...editTypeForm.errors,
                            }}
                        />
                        <div className="grid gap-6 lg:grid-cols-2">
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    newCategoryForm.post(
                                        '/admin/settings/service-categories',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                newCategoryForm.reset(),
                                        },
                                    );
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                            >
                                <h2 className="text-sm font-semibold text-ustp-navy">
                                    Add Service Category
                                </h2>
                                <div className="mt-3 space-y-3">
                                    <Input
                                        placeholder="Category name"
                                        value={
                                            newCategoryForm.data.category_name
                                        }
                                        onChange={(e) =>
                                            newCategoryForm.setData(
                                                'category_name',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <Input
                                        placeholder="Description (optional)"
                                        value={newCategoryForm.data.description}
                                        onChange={(e) =>
                                            newCategoryForm.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <Button
                                        type="submit"
                                        className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                    >
                                        <Plus className="size-4" />
                                        Add Category
                                    </Button>
                                </div>
                            </form>

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    newTypeForm.post(
                                        '/admin/settings/service-types',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                newTypeForm.setData({
                                                    ...newTypeForm.data,
                                                    service_name: '',
                                                    default_action: '',
                                                }),
                                        },
                                    );
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                            >
                                <h2 className="text-sm font-semibold text-ustp-navy">
                                    Add Service Type
                                </h2>
                                <div className="mt-3 space-y-3">
                                    <Select
                                        value={newTypeForm.data.category_id}
                                        onValueChange={(value) =>
                                            newTypeForm.setData(
                                                'category_id',
                                                value,
                                            )
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Select category" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {serviceCategories.map((cat) => (
                                                <SelectItem
                                                    key={cat.id}
                                                    value={String(cat.id)}
                                                >
                                                    {cat.category_name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Input
                                        placeholder="Service name"
                                        value={newTypeForm.data.service_name}
                                        onChange={(e) =>
                                            newTypeForm.setData(
                                                'service_name',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <Input
                                        placeholder="Default action (e.g. Installation, Troubleshoot)"
                                        value={newTypeForm.data.default_action}
                                        onChange={(e) =>
                                            newTypeForm.setData(
                                                'default_action',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <Button
                                        type="submit"
                                        className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                    >
                                        <Plus className="size-4" />
                                        Add Service Type
                                    </Button>
                                </div>
                            </form>
                        </div>

                        <div className="space-y-4">
                            {serviceCategories.map((cat) => (
                                <section
                                    key={cat.id}
                                    className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-5 py-3.5">
                                        {editingCategoryId === cat.id ? (
                                            <form
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    editCategoryForm.put(
                                                        `/admin/settings/service-categories/${cat.id}`,
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                setEditingCategoryId(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                                className="flex flex-1 flex-wrap items-center gap-2"
                                            >
                                                <Input
                                                    className="w-56"
                                                    value={
                                                        editCategoryForm.data
                                                            .category_name
                                                    }
                                                    onChange={(e) =>
                                                        editCategoryForm.setData(
                                                            'category_name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                                <Input
                                                    className="w-64"
                                                    value={
                                                        editCategoryForm.data
                                                            .description
                                                    }
                                                    onChange={(e) =>
                                                        editCategoryForm.setData(
                                                            'description',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <Button type="submit" size="sm">
                                                    Save
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setEditingCategoryId(
                                                            null,
                                                        )
                                                    }
                                                >
                                                    Cancel
                                                </Button>
                                            </form>
                                        ) : (
                                            <>
                                                <div>
                                                    <p className="text-sm font-semibold text-ustp-navy">
                                                        {cat.category_name}
                                                    </p>
                                                    {cat.description && (
                                                        <p className="text-xs text-slate-500">
                                                            {cat.description}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            setEditingCategoryId(
                                                                cat.id,
                                                            );
                                                            editCategoryForm.setData(
                                                                {
                                                                    category_name:
                                                                        cat.category_name,
                                                                    description:
                                                                        cat.description ??
                                                                        '',
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <Pencil className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-red-600"
                                                        onClick={() =>
                                                            handleDelete(
                                                                `/admin/settings/service-categories/${cat.id}`,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </>
                                        )}
                                    </div>

                                    <div className="divide-y divide-slate-100">
                                        {cat.service_types.map((type) => (
                                            <div
                                                key={type.id}
                                                className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm"
                                            >
                                                {editingTypeId === type.id ? (
                                                    <form
                                                        onSubmit={(e) => {
                                                            e.preventDefault();
                                                            editTypeForm.put(
                                                                `/admin/settings/service-types/${type.id}`,
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess:
                                                                        () =>
                                                                            setEditingTypeId(
                                                                                null,
                                                                            ),
                                                                },
                                                            );
                                                        }}
                                                        className="flex flex-1 flex-wrap items-center gap-2"
                                                    >
                                                        <Input
                                                            className="w-52"
                                                            value={
                                                                editTypeForm
                                                                    .data
                                                                    .service_name
                                                            }
                                                            onChange={(e) =>
                                                                editTypeForm.setData(
                                                                    'service_name',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            required
                                                        />
                                                        <Input
                                                            className="w-44"
                                                            placeholder="Default action"
                                                            value={
                                                                editTypeForm
                                                                    .data
                                                                    .default_action
                                                            }
                                                            onChange={(e) =>
                                                                editTypeForm.setData(
                                                                    'default_action',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                        >
                                                            Save
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setEditingTypeId(
                                                                    null,
                                                                )
                                                            }
                                                        >
                                                            Cancel
                                                        </Button>
                                                    </form>
                                                ) : (
                                                    <>
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-medium text-slate-700">
                                                                {
                                                                    type.service_name
                                                                }
                                                            </span>
                                                            {type.default_action && (
                                                                <Badge variant="outline">
                                                                    {
                                                                        type.default_action
                                                                    }
                                                                </Badge>
                                                            )}
                                                            <span className="text-xs text-slate-400">
                                                                (
                                                                {
                                                                    type.request_services_count
                                                                }{' '}
                                                                requests)
                                                            </span>
                                                        </div>
                                                        <div className="flex gap-1">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    setEditingTypeId(
                                                                        type.id,
                                                                    );
                                                                    editTypeForm.setData(
                                                                        {
                                                                            category_id:
                                                                                String(
                                                                                    type.category_id,
                                                                                ),
                                                                            service_name:
                                                                                type.service_name,
                                                                            default_action:
                                                                                type.default_action ??
                                                                                '',
                                                                        },
                                                                    );
                                                                }}
                                                            >
                                                                <Pencil className="size-3.5" />
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="text-red-600"
                                                                onClick={() =>
                                                                    handleDelete(
                                                                        `/admin/settings/service-types/${type.id}`,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        </div>
                                                    </>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'academics' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <div className="lg:col-span-2">
                            <FormErrorSummary
                                errors={{
                                    ...newProgramForm.errors,
                                    ...editProgramForm.errors,
                                    ...newDepartmentForm.errors,
                                    ...editDepartmentForm.errors,
                                }}
                            />
                        </div>
                        <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Academic Programs (Student Registration)
                            </h2>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    newProgramForm.post(
                                        '/admin/settings/programs',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                newProgramForm.reset(),
                                        },
                                    );
                                }}
                                className="flex flex-wrap gap-2"
                            >
                                <Input
                                    className="w-28"
                                    placeholder="Code (BSIT)"
                                    value={newProgramForm.data.code}
                                    onChange={(e) =>
                                        newProgramForm.setData(
                                            'code',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <Input
                                    className="min-w-48 flex-1"
                                    placeholder="Full program name"
                                    value={newProgramForm.data.name}
                                    onChange={(e) =>
                                        newProgramForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <Button
                                    type="submit"
                                    className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    <Plus className="size-4" />
                                    Add
                                </Button>
                            </form>

                            <div className="divide-y divide-slate-100 border-t pt-2">
                                {programs.map((program) => (
                                    <div
                                        key={program.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                                    >
                                        {editingProgramId === program.id ? (
                                            <form
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    editProgramForm.put(
                                                        `/admin/settings/programs/${program.id}`,
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                setEditingProgramId(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                                className="flex flex-1 flex-wrap gap-2"
                                            >
                                                <Input
                                                    className="w-24"
                                                    value={
                                                        editProgramForm.data
                                                            .code
                                                    }
                                                    onChange={(e) =>
                                                        editProgramForm.setData(
                                                            'code',
                                                            e.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                                <Input
                                                    className="flex-1"
                                                    value={
                                                        editProgramForm.data
                                                            .name
                                                    }
                                                    onChange={(e) =>
                                                        editProgramForm.setData(
                                                            'name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                                <Button type="submit" size="sm">
                                                    Save
                                                </Button>
                                            </form>
                                        ) : (
                                            <>
                                                <div>
                                                    <span className="font-mono text-xs font-semibold text-ustp-navy">
                                                        {program.code}
                                                    </span>{' '}
                                                    <span className="text-slate-700">
                                                        {program.name}
                                                    </span>
                                                </div>
                                                <div className="flex gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            setEditingProgramId(
                                                                program.id,
                                                            );
                                                            editProgramForm.setData(
                                                                {
                                                                    code: program.code,
                                                                    name: program.name,
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <Pencil className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-red-600"
                                                        onClick={() =>
                                                            handleDelete(
                                                                `/admin/settings/programs/${program.id}`,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Departments &amp; Offices
                            </h2>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    newDepartmentForm.post(
                                        '/admin/settings/departments',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                newDepartmentForm.reset(),
                                        },
                                    );
                                }}
                                className="flex gap-2"
                            >
                                <Input
                                    placeholder="Department or office name"
                                    value={newDepartmentForm.data.name}
                                    onChange={(e) =>
                                        newDepartmentForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <Button
                                    type="submit"
                                    className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    <Plus className="size-4" />
                                    Add
                                </Button>
                            </form>

                            <div className="divide-y divide-slate-100 border-t pt-2">
                                {departments.map((department) => (
                                    <div
                                        key={department.id}
                                        className="flex items-center justify-between gap-2 py-2.5 text-sm"
                                    >
                                        {editingDepartmentId ===
                                        department.id ? (
                                            <form
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    editDepartmentForm.put(
                                                        `/admin/settings/departments/${department.id}`,
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                setEditingDepartmentId(
                                                                    null,
                                                                ),
                                                        },
                                                    );
                                                }}
                                                className="flex flex-1 gap-2"
                                            >
                                                <Input
                                                    value={
                                                        editDepartmentForm.data
                                                            .name
                                                    }
                                                    onChange={(e) =>
                                                        editDepartmentForm.setData(
                                                            'name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                                <Button type="submit" size="sm">
                                                    Save
                                                </Button>
                                            </form>
                                        ) : (
                                            <>
                                                <span className="text-slate-700">
                                                    {department.name}
                                                </span>
                                                <div className="flex gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            setEditingDepartmentId(
                                                                department.id,
                                                            );
                                                            editDepartmentForm.setData(
                                                                {
                                                                    name: department.name,
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <Pencil className="size-3.5" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-red-600"
                                                        onClick={() =>
                                                            handleDelete(
                                                                `/admin/settings/departments/${department.id}`,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </section>
                    </div>
                )}
            </div>
        </>
    );
}
