import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, Wrench, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormErrorSummary from '@/components/form-error-summary';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type AdminServiceTypeItem = {
    id: number;
    category_id: number;
    name: string;
    default_action: string | null;
    requires_repair_report: boolean;
    student_eligible: boolean;
    sort_order: number;
    is_active: boolean;
    job_request_services_count?: number;
};

export type AdminServiceCategoryItem = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    service_types: AdminServiceTypeItem[];
};

type Props = {
    categories: AdminServiceCategoryItem[];
};

export default function IctServiceCatalogTab({ categories }: Props) {
    const [catalogError, setCatalogError] = useState<string | null>(null);
    const [editingCategoryId, setEditingCategoryId] = useState<number | null>(
        null,
    );
    const [editingTypeId, setEditingTypeId] = useState<number | null>(null);

    const newCategoryForm = useForm({
        name: '',
        description: '',
    });

    const editCategoryForm = useForm({
        name: '',
        description: '',
        is_active: true,
    });

    const newTypeForm = useForm({
        category_id: categories[0] ? String(categories[0].id) : '',
        name: '',
        default_action: '',
        requires_repair_report: false,
        student_eligible: false,
    });

    const editTypeForm = useForm({
        category_id: '',
        name: '',
        default_action: '',
        requires_repair_report: false,
        student_eligible: false,
        is_active: true,
    });

    function runDelete(url: string) {
        setCatalogError(null);
        router.delete(url, {
            preserveScroll: true,
            onError: (errors) => {
                const first = Object.values(errors)[0];

                if (typeof first === 'string') {
                    setCatalogError(first);
                }
            },
            onSuccess: () => {
                toast.success('Removed catalog item.');
            },
        });
    }

    function toggleCategoryActive(category: AdminServiceCategoryItem) {
        router.put(
            `/admin/settings/service-categories/${category.id}`,
            {
                name: category.name,
                description: category.description ?? '',
                sort_order: category.sort_order,
                is_active: !category.is_active,
            },
            { preserveScroll: true },
        );
    }

    function toggleTypeActive(type: AdminServiceTypeItem) {
        router.put(
            `/admin/settings/service-types/${type.id}`,
            {
                category_id: type.category_id,
                name: type.name,
                default_action: type.default_action ?? '',
                requires_repair_report: type.requires_repair_report,
                student_eligible: type.student_eligible,
                sort_order: type.sort_order,
                is_active: !type.is_active,
            },
            { preserveScroll: true },
        );
    }

    return (
        <div className="space-y-6">
            <FormErrorSummary
                errors={{
                    ...newCategoryForm.errors,
                    ...editCategoryForm.errors,
                    ...newTypeForm.errors,
                    ...editTypeForm.errors,
                }}
            />

            {catalogError && (
                <div
                    role="alert"
                    className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700"
                >
                    {catalogError}
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                {/* Add Category */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        setCatalogError(null);
                        newCategoryForm.post(
                            '/admin/settings/service-categories',
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    newCategoryForm.reset();
                                    toast.success('Service category added.');
                                },
                            },
                        );
                    }}
                    className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 className="text-sm font-semibold text-ustp-navy">
                        Add ICT Service Category
                    </h2>
                    <div className="mt-4 space-y-3">
                        <Input
                            placeholder="Category Name (e.g. Audio-Visual Support)"
                            value={newCategoryForm.data.name}
                            onChange={(e) =>
                                newCategoryForm.setData('name', e.target.value)
                            }
                            required
                        />
                        <Input
                            placeholder="Short description (optional)"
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
                            disabled={newCategoryForm.processing}
                            className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                        >
                            <Plus className="mr-1.5 size-4" />
                            Add Category
                        </Button>
                    </div>
                </form>

                {/* Add Service Type */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        setCatalogError(null);
                        newTypeForm.post('/admin/settings/service-types', {
                            preserveScroll: true,
                            onSuccess: () => {
                                newTypeForm.setData({
                                    ...newTypeForm.data,
                                    name: '',
                                    default_action: '',
                                    requires_repair_report: false,
                                    student_eligible: false,
                                });
                                toast.success('Service type added.');
                            },
                        });
                    }}
                    className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <h2 className="text-sm font-semibold text-ustp-navy">
                        Add ICT Service Type
                    </h2>
                    <div className="mt-4 space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Select
                                value={newTypeForm.data.category_id}
                                onValueChange={(val) =>
                                    newTypeForm.setData('category_id', val)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Choose category" />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((cat) => (
                                        <SelectItem
                                            key={cat.id}
                                            value={String(cat.id)}
                                        >
                                            {cat.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Input
                                placeholder="Service Type Name"
                                value={newTypeForm.data.name}
                                onChange={(e) =>
                                    newTypeForm.setData('name', e.target.value)
                                }
                                required
                            />
                        </div>
                        <Input
                            placeholder="Default Action (e.g. Troubleshoot, Repair, Installation)"
                            value={newTypeForm.data.default_action}
                            onChange={(e) =>
                                newTypeForm.setData(
                                    'default_action',
                                    e.target.value,
                                )
                            }
                        />
                        <div className="flex flex-wrap gap-4 pt-1">
                            <label className="flex items-center gap-2 text-xs text-slate-700">
                                <Checkbox
                                    checked={
                                        newTypeForm.data.requires_repair_report
                                    }
                                    onCheckedChange={(checked) =>
                                        newTypeForm.setData(
                                            'requires_repair_report',
                                            checked === true,
                                        )
                                    }
                                />
                                Requires Repair Report Approval
                            </label>
                            <label className="flex items-center gap-2 text-xs text-slate-700">
                                <Checkbox
                                    checked={newTypeForm.data.student_eligible}
                                    onCheckedChange={(checked) =>
                                        newTypeForm.setData(
                                            'student_eligible',
                                            checked === true,
                                        )
                                    }
                                />
                                Eligible for Student Requests
                            </label>
                        </div>
                        <Button
                            type="submit"
                            disabled={
                                newTypeForm.processing ||
                                categories.length === 0
                            }
                            className="bg-ustp-navy text-white hover:bg-ustp-navy-dark"
                        >
                            <Plus className="mr-1.5 size-4" />
                            Add Service Type
                        </Button>
                    </div>
                </form>
            </div>

            {/* Existing Catalog List */}
            <div className="space-y-4">
                {categories.map((category) => (
                    <section
                        key={category.id}
                        className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-5 py-3.5">
                            {editingCategoryId === category.id ? (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        editCategoryForm.put(
                                            `/admin/settings/service-categories/${category.id}`,
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setEditingCategoryId(null),
                                            },
                                        );
                                    }}
                                    className="flex flex-1 flex-wrap items-center gap-2"
                                >
                                    <Input
                                        value={editCategoryForm.data.name}
                                        onChange={(e) =>
                                            editCategoryForm.setData(
                                                'name',
                                                e.target.value,
                                            )
                                        }
                                        className="w-56 bg-white"
                                        required
                                    />
                                    <Input
                                        value={
                                            editCategoryForm.data.description
                                        }
                                        onChange={(e) =>
                                            editCategoryForm.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Description"
                                        className="flex-1 bg-white"
                                    />
                                    <Button type="submit" size="sm">
                                        Save
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setEditingCategoryId(null)
                                        }
                                    >
                                        <X className="size-4" />
                                    </Button>
                                </form>
                            ) : (
                                <>
                                    <div className="flex items-center gap-2.5">
                                        <Wrench className="size-4 text-ustp-navy" />
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <span className="font-semibold text-ustp-navy">
                                                    {category.name}
                                                </span>
                                                {!category.is_active && (
                                                    <Badge variant="outline">
                                                        Inactive
                                                    </Badge>
                                                )}
                                            </div>
                                            {category.description && (
                                                <p className="text-xs text-slate-500">
                                                    {category.description}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                toggleCategoryActive(category)
                                            }
                                            className="h-8 text-xs"
                                        >
                                            {category.is_active
                                                ? 'Deactivate'
                                                : 'Activate'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => {
                                                setEditingCategoryId(
                                                    category.id,
                                                );
                                                editCategoryForm.setData({
                                                    name: category.name,
                                                    description:
                                                        category.description ??
                                                        '',
                                                    is_active:
                                                        category.is_active,
                                                });
                                            }}
                                        >
                                            <Pencil className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-red-600"
                                            disabled={
                                                category.service_types.length >
                                                0
                                            }
                                            onClick={() =>
                                                runDelete(
                                                    `/admin/settings/service-categories/${category.id}`,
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
                            {category.service_types.map((type) => (
                                <div
                                    key={type.id}
                                    className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-xs"
                                >
                                    {editingTypeId === type.id ? (
                                        <form
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                editTypeForm.put(
                                                    `/admin/settings/service-types/${type.id}`,
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () =>
                                                            setEditingTypeId(
                                                                null,
                                                            ),
                                                    },
                                                );
                                            }}
                                            className="flex flex-1 flex-wrap items-center gap-2"
                                        >
                                            <Input
                                                value={editTypeForm.data.name}
                                                onChange={(e) =>
                                                    editTypeForm.setData(
                                                        'name',
                                                        e.target.value,
                                                    )
                                                }
                                                className="w-48"
                                                required
                                            />
                                            <Input
                                                value={
                                                    editTypeForm.data
                                                        .default_action
                                                }
                                                onChange={(e) =>
                                                    editTypeForm.setData(
                                                        'default_action',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Default Action"
                                                className="w-40"
                                            />
                                            <Label className="flex items-center gap-1.5">
                                                <Checkbox
                                                    checked={
                                                        editTypeForm.data
                                                            .requires_repair_report
                                                    }
                                                    onCheckedChange={(c) =>
                                                        editTypeForm.setData(
                                                            'requires_repair_report',
                                                            c === true,
                                                        )
                                                    }
                                                />
                                                Repair Report
                                            </Label>
                                            <Label className="flex items-center gap-1.5">
                                                <Checkbox
                                                    checked={
                                                        editTypeForm.data
                                                            .student_eligible
                                                    }
                                                    onCheckedChange={(c) =>
                                                        editTypeForm.setData(
                                                            'student_eligible',
                                                            c === true,
                                                        )
                                                    }
                                                />
                                                Student Eligible
                                            </Label>
                                            <Button type="submit" size="sm">
                                                Save
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    setEditingTypeId(null)
                                                }
                                            >
                                                <X className="size-3.5" />
                                            </Button>
                                        </form>
                                    ) : (
                                        <>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium text-slate-800">
                                                    {type.name}
                                                </span>
                                                {type.default_action && (
                                                    <Badge variant="outline">
                                                        {type.default_action}
                                                    </Badge>
                                                )}
                                                {type.requires_repair_report && (
                                                    <Badge className="bg-amber-100 text-amber-800">
                                                        Repair Approval Required
                                                    </Badge>
                                                )}
                                                {type.student_eligible && (
                                                    <Badge className="bg-emerald-100 text-emerald-800">
                                                        Student Eligible
                                                    </Badge>
                                                )}
                                                {!type.is_active && (
                                                    <Badge variant="outline">
                                                        Inactive
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-1">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        toggleTypeActive(type)
                                                    }
                                                    className="h-7 px-2.5 text-[11px]"
                                                >
                                                    {type.is_active
                                                        ? 'Deactivate'
                                                        : 'Activate'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => {
                                                        setEditingTypeId(
                                                            type.id,
                                                        );
                                                        editTypeForm.setData({
                                                            category_id: String(
                                                                type.category_id,
                                                            ),
                                                            name: type.name,
                                                            default_action:
                                                                type.default_action ??
                                                                '',
                                                            requires_repair_report:
                                                                type.requires_repair_report,
                                                            student_eligible:
                                                                type.student_eligible,
                                                            is_active:
                                                                type.is_active,
                                                        });
                                                    }}
                                                >
                                                    <Pencil className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-red-600"
                                                    disabled={
                                                        (type.job_request_services_count ??
                                                            0) > 0
                                                    }
                                                    onClick={() =>
                                                        runDelete(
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
    );
}
