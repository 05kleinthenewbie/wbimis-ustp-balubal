import { Head, router, useForm } from '@inertiajs/react';
import {
    Building2,
    Check,
    GraduationCap,
    Pencil,
    Plus,
    Settings,
    SlidersHorizontal,
    Star,
    Trash2,
    Wrench,
    X,
} from 'lucide-react';
import { useState } from 'react';
import IctServiceCatalogTab from '@/components/admin/IctServiceCatalogTab';
import type { AdminServiceCategoryItem } from '@/components/admin/IctServiceCatalogTab';
import IctSupportConfigTab from '@/components/admin/IctSupportConfigTab';
import type { IctSupportSettingsPayload } from '@/components/admin/IctSupportConfigTab';
import FormErrorSummary from '@/components/form-error-summary';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type CampusItem = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    is_default: boolean;
    users_count: number;
    facilities_count: number;
    inventory_items_count: number;
    job_requests_count?: number;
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
    campuses: CampusItem[];
    programs: ProgramItem[];
    departments: DepartmentItem[];
    activeCampus: { id: number; code: string; name: string } | null;
    ictSettings: IctSupportSettingsPayload;
    serviceCategories: AdminServiceCategoryItem[];
};

type TabKey = 'campuses' | 'academics' | 'ict_support' | 'service_catalog';

export default function AdminSystemSettings({
    campuses,
    programs,
    departments,
    activeCampus,
    ictSettings,
    serviceCategories,
}: Props) {
    const [tab, setTab] = useState<TabKey>('campuses');
    const [actionError, setActionError] = useState<string | null>(null);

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

    const tabs: { key: TabKey; label: string; icon: typeof Building2 }[] = [
        {
            key: 'campuses',
            label: `Campuses (${campuses.length})`,
            icon: Building2,
        },
        {
            key: 'academics',
            label: `Programs & Departments (${programs.length + departments.length})`,
            icon: GraduationCap,
        },
        {
            key: 'ict_support',
            label: 'ICT Support & SLA',
            icon: SlidersHorizontal,
        },
        {
            key: 'service_catalog',
            label: `Service Catalog (${serviceCategories.length})`,
            icon: Wrench,
        },
    ];

    return (
        <>
            <Head title="System & ICT Settings" />

            <div className="flex flex-1 flex-col gap-6 bg-slate-50 p-4 text-slate-800 md:p-6 lg:p-8">
                <PageHeader
                    title="System & ICT Settings"
                    description="Configure USTP campuses, academic programs, departments, SLA policies, holidays, and ICT service categories."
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

                {tab === 'ict_support' && (
                    <IctSupportConfigTab
                        settings={ictSettings}
                        activeCampus={activeCampus}
                    />
                )}

                {tab === 'service_catalog' && (
                    <IctServiceCatalogTab categories={serviceCategories} />
                )}
            </div>
        </>
    );
}
