import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Building2,
    CheckSquare,
    FileUp,
    Laptop,
    Send,
    ShieldCheck,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { BackButton } from '@/components/back-button';
import FormErrorSummary from '@/components/form-error-summary';
import type { SelectedInventoryItem } from '@/components/ict-support/InventoryAssetPicker';
import { InventoryAssetPicker } from '@/components/ict-support/InventoryAssetPicker';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatChannelLabel, formatFileSize } from '@/lib/ict-support';
import type {
    CampusOption,
    DepartmentOption,
    DpmFormMetadata,
    IctServiceCategoryOption,
    InventoryAssetOption,
    SlaReferenceConfig,
} from '@/types';

type SelectedServiceLine = {
    service_type_id: number;
    action_requested: string;
    quantity: number;
    other_specification: string;
};

type Props = {
    categories: IctServiceCategoryOption[];
    campuses: CampusOption[];
    departments: DepartmentOption[];
    inventoryItems: InventoryAssetOption[];
    dpmMetadata: DpmFormMetadata;
    slaReference: SlaReferenceConfig;
    isStudent: boolean;
    canSelectCampus?: boolean;
    canSelectChannel: boolean;
    channels: string[];
    defaults: {
        requester_name: string;
        requester_email: string;
        requester_contact: string;
        campus_id: number | null;
        department_id: number | null;
        department_label: string;
        id_number: string;
        role_label: string;
    };
};

const MAX_ATTACHMENTS = 5;
const MAX_FILE_SIZE_BYTES = 5 * 1024 * 1024;
const ALLOWED_EXTENSIONS = [
    'pdf',
    'jpg',
    'jpeg',
    'png',
    'webp',
    'doc',
    'docx',
    'txt',
    'log',
];

const NONE_VALUE = '__none__';

const fieldClass =
    'border-slate-300 bg-white text-slate-800 placeholder:text-slate-400 focus-visible:border-ustp-gold/40 focus-visible:ring-1 focus-visible:ring-ustp-gold/20';

export default function JobRequestCreate({
    categories,
    campuses,
    departments,
    inventoryItems,
    dpmMetadata,
    slaReference,
    isStudent,
    canSelectCampus = false,
    canSelectChannel,
    channels,
    defaults,
}: Props) {
    const [attachmentNotice, setAttachmentNotice] = useState<string | null>(
        null,
    );

    const { data, setData, post, processing, errors, transform } = useForm({
        campus_id: defaults.campus_id ? String(defaults.campus_id) : '',
        department_id: defaults.department_id
            ? String(defaults.department_id)
            : '',
        requester_contact: defaults.requester_contact,
        request_channel: 'portal',
        location: '',
        problem_description: '',
        affects_entire_department: false,
        is_urgent: false,
        remote_support_requested: false,
        remote_support_permitted: false,
        services: [] as SelectedServiceLine[],
        items: [] as SelectedInventoryItem[],
        attachments: [] as File[],
    });

    const serviceTypeMap = useMemo(() => {
        const map = new Map<
            number,
            {
                id: number;
                name: string;
                default_action: string | null;
                requires_repair_report: boolean;
            }
        >();

        for (const cat of categories) {
            for (const type of cat.service_types ?? []) {
                map.set(type.id, type);
            }
        }

        return map;
    }, [categories]);

    const selectedServiceIds = useMemo(
        () => new Set(data.services.map((line) => line.service_type_id)),
        [data.services],
    );

    const includesRepairService = useMemo(
        () =>
            data.services.some(
                (line) =>
                    serviceTypeMap.get(line.service_type_id)
                        ?.requires_repair_report ?? false,
            ),
        [data.services, serviceTypeMap],
    );

    function toggleServiceType(typeId: number) {
        if (selectedServiceIds.has(typeId)) {
            setData(
                'services',
                data.services.filter(
                    (line) => line.service_type_id !== typeId,
                ),
            );

            return;
        }

        const typeDef = serviceTypeMap.get(typeId);

        setData('services', [
            ...data.services,
            {
                service_type_id: typeId,
                action_requested: typeDef?.default_action ?? '',
                quantity: 1,
                other_specification: '',
            },
        ]);
    }

    function updateServiceLine(
        typeId: number,
        patch: Partial<SelectedServiceLine>,
    ) {
        setData(
            'services',
            data.services.map((line) =>
                line.service_type_id === typeId ? { ...line, ...patch } : line,
            ),
        );
    }

    function handleAttachmentChange(files: FileList | null) {
        if (!files || files.length === 0) {
            return;
        }

        const incoming = Array.from(files);
        const accepted: File[] = [...data.attachments];
        const rejectedMessages: string[] = [];

        for (const file of incoming) {
            if (accepted.length >= MAX_ATTACHMENTS) {
                rejectedMessages.push(
                    `Maximum of ${MAX_ATTACHMENTS} files allowed per request.`,
                );

                break;
            }

            const ext = file.name.split('.').pop()?.toLowerCase() ?? '';

            if (!ALLOWED_EXTENSIONS.includes(ext)) {
                rejectedMessages.push(
                    `${file.name}: unsupported file type.`,
                );

                continue;
            }

            if (file.size > MAX_FILE_SIZE_BYTES) {
                rejectedMessages.push(
                    `${file.name}: exceeds 5 MB upload limit.`,
                );

                continue;
            }

            accepted.push(file);
        }

        if (rejectedMessages.length > 0) {
            setAttachmentNotice(rejectedMessages.join(' '));
        } else {
            setAttachmentNotice(null);
        }

        setData('attachments', accepted);
    }

    function removeAttachment(index: number) {
        setData(
            'attachments',
            data.attachments.filter((_, idx) => idx !== index),
        );
    }

    function handleSubmit(event: React.FormEvent) {
        event.preventDefault();

        transform((formData) => ({
            ...formData,
            campus_id: formData.campus_id ? Number(formData.campus_id) : null,
            department_id: formData.department_id
                ? Number(formData.department_id)
                : null,
            affects_entire_department: formData.affects_entire_department
                ? 1
                : 0,
            is_urgent: formData.is_urgent ? 1 : 0,
            remote_support_requested: formData.remote_support_requested ? 1 : 0,
            remote_support_permitted: formData.remote_support_permitted ? 1 : 0,
        }));

        post('/ict-support/requests', {
            forceFormData: true,
            onError: () => {
                toast.error('Please review the highlighted fields before submitting.');
            },
        });
    }

    return (
        <>
            <Head title="Submit ICT Job Request" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-5xl space-y-6">
                    <div className="flex items-center justify-between gap-3">
                        <BackButton href="/ict-support/requests" />
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <Badge
                                variant="outline"
                                className="border-ustp-navy/20 bg-white font-semibold text-ustp-navy"
                            >
                                {dpmMetadata.doc_code}
                            </Badge>
                            <Badge
                                variant="outline"
                                className="border-slate-200 bg-white text-slate-600"
                            >
                                Rev. {dpmMetadata.revision_no} ({dpmMetadata.effective_date})
                            </Badge>
                        </div>
                    </div>

                    <PageHeader
                        title="ICT Job Request Form"
                        description="Submit a technical support or repair request under DPM-USTP-ICT-001."
                        icon={CheckSquare}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="border-slate-200 bg-white text-xs text-slate-700"
                            >
                                <Link href="/ict-support/requests">
                                    My Job Requests
                                </Link>
                            </Button>
                        }
                    />

                    {isStudent && (
                        <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-200">
                            <AlertCircle className="mt-0.5 size-4 shrink-0" />
                            <div>
                                <p className="font-semibold">
                                    Student Technical Support Scope
                                </p>
                                <p className="mt-0.5 leading-5 opacity-90">
                                    Student requests are scoped to E-mail and Microsoft 365 account or access issues under Information System Services.
                                </p>
                            </div>
                        </div>
                    )}

                    <FormErrorSummary
                        errors={errors as Record<string, string | undefined>}
                        labels={{
                            services: 'Requested ICT Services',
                            problem_description: 'Problem Description',
                            attachments: 'Attachments',
                            campus_id: 'Campus',
                            department_id: 'Department / Office',
                        }}
                    />

                    <form onSubmit={handleSubmit} className="space-y-6">
                        {/* Document Control & Requestor Info */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                <div className="flex items-center gap-2.5">
                                    <div className="flex size-9 items-center justify-center rounded-xl bg-ustp-navy/5 text-ustp-navy">
                                        <UserRound className="size-4" />
                                    </div>
                                    <div>
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Requestor & Office Information
                                        </h2>
                                        <p className="text-xs text-slate-500">
                                            Populated from your verified USTP portal profile.
                                        </p>
                                    </div>
                                </div>
                                <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-right">
                                    <p className="text-[10px] font-medium tracking-wider text-slate-400 uppercase">
                                        Job Request No.
                                    </p>
                                    <p className="text-xs font-semibold text-ustp-navy">
                                        Auto-generated on submit (JRF-YYYY-NNNNN)
                                    </p>
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <Label className="text-xs text-slate-600">
                                        Requestor Name
                                    </Label>
                                    <Input
                                        value={defaults.requester_name}
                                        readOnly
                                        disabled
                                        className="mt-1.5 bg-slate-50 text-slate-700"
                                    />
                                </div>

                                <div>
                                    <Label className="text-xs text-slate-600">
                                        Role / ID Number
                                    </Label>
                                    <Input
                                        value={
                                            defaults.id_number
                                                ? `${defaults.role_label} (${defaults.id_number})`
                                                : defaults.role_label
                                        }
                                        readOnly
                                        disabled
                                        className="mt-1.5 bg-slate-50 text-slate-700"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="requester_contact"
                                        className="text-xs text-slate-600"
                                    >
                                        Contact Number
                                    </Label>
                                    <Input
                                        id="requester_contact"
                                        value={data.requester_contact}
                                        onChange={(e) =>
                                            setData(
                                                'requester_contact',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. 09XX XXX XXXX"
                                        className={`mt-1.5 ${fieldClass}`}
                                    />
                                    <InputError
                                        message={errors.requester_contact}
                                        className="mt-1"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="campus_id"
                                        className="text-xs text-slate-600"
                                    >
                                        USTP Campus
                                    </Label>
                                    {canSelectCampus || !defaults.campus_id ? (
                                        <Select
                                            value={data.campus_id || NONE_VALUE}
                                            onValueChange={(val) =>
                                                setData(
                                                    'campus_id',
                                                    val === NONE_VALUE
                                                        ? ''
                                                        : val,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="campus_id"
                                                className={`mt-1.5 ${fieldClass}`}
                                            >
                                                <SelectValue placeholder="Select campus" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE_VALUE}>
                                                    Default Campus
                                                </SelectItem>
                                                {campuses.map((campus) => (
                                                    <SelectItem
                                                        key={campus.id}
                                                        value={String(
                                                            campus.id,
                                                        )}
                                                    >
                                                        {campus.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    ) : (
                                        <Input
                                            id="campus_id"
                                            value={
                                                campuses.find(
                                                    (c) =>
                                                        String(c.id) ===
                                                        data.campus_id,
                                                )?.name ?? 'Assigned Campus'
                                            }
                                            readOnly
                                            disabled
                                            className="mt-1.5 bg-slate-50 text-slate-700"
                                        />
                                    )}
                                    <InputError
                                        message={errors.campus_id}
                                        className="mt-1"
                                    />
                                </div>

                                {!isStudent ? (
                                    <div>
                                        <Label
                                            htmlFor="department_id"
                                            className="text-xs text-slate-600"
                                        >
                                            Department / Unit
                                        </Label>
                                        <Select
                                            value={
                                                data.department_id || NONE_VALUE
                                            }
                                            onValueChange={(val) =>
                                                setData(
                                                    'department_id',
                                                    val === NONE_VALUE
                                                        ? ''
                                                        : val,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="department_id"
                                                className={`mt-1.5 ${fieldClass}`}
                                            >
                                                <SelectValue placeholder="Select department" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE_VALUE}>
                                                    {defaults.department_label ||
                                                        'Select department'}
                                                </SelectItem>
                                                {departments.map((dept) => (
                                                    <SelectItem
                                                        key={dept.id}
                                                        value={String(dept.id)}
                                                    >
                                                        {dept.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.department_id}
                                            className="mt-1"
                                        />
                                    </div>
                                ) : (
                                    <div>
                                        <Label className="text-xs text-slate-600">
                                            Academic Program
                                        </Label>
                                        <Input
                                            value={
                                                defaults.department_label ||
                                                'Student Account'
                                            }
                                            readOnly
                                            disabled
                                            className="mt-1.5 bg-slate-50 text-slate-700"
                                        />
                                    </div>
                                )}

                                <div>
                                    <Label
                                        htmlFor="location"
                                        className="text-xs text-slate-600"
                                    >
                                        Specific Room / Location
                                    </Label>
                                    <Input
                                        id="location"
                                        value={data.location}
                                        onChange={(e) =>
                                            setData('location', e.target.value)
                                        }
                                        placeholder="e.g. ICT Lab 1, Faculty Room"
                                        className={`mt-1.5 ${fieldClass}`}
                                    />
                                    <InputError
                                        message={errors.location}
                                        className="mt-1"
                                    />
                                </div>

                                {canSelectChannel && (
                                    <div>
                                        <Label
                                            htmlFor="request_channel"
                                            className="text-xs text-slate-600"
                                        >
                                            Request Intake Channel
                                        </Label>
                                        <Select
                                            value={data.request_channel}
                                            onValueChange={(val) =>
                                                setData('request_channel', val)
                                            }
                                        >
                                            <SelectTrigger
                                                id="request_channel"
                                                className={`mt-1.5 ${fieldClass}`}
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {channels.map((channel) => (
                                                    <SelectItem
                                                        key={channel}
                                                        value={channel}
                                                    >
                                                        {formatChannelLabel(
                                                            channel,
                                                        )}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.request_channel}
                                            className="mt-1"
                                        />
                                    </div>
                                )}
                            </div>
                        </section>

                        {/* FM-USTP-ICT-001 Service Selection */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                <div className="flex items-center gap-2.5">
                                    <div className="flex size-9 items-center justify-center rounded-xl bg-ustp-navy/5 text-ustp-navy">
                                        <Building2 className="size-4" />
                                    </div>
                                    <div>
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Requested ICT Services{' '}
                                            <span className="text-rose-500">
                                                *
                                            </span>
                                        </h2>
                                        <p className="text-xs text-slate-500">
                                            Select one or more service types from FM-USTP-ICT-001 and specify the action and unit count.
                                        </p>
                                    </div>
                                </div>
                                {includesRepairService && (
                                    <Badge
                                        variant="outline"
                                        className="border-amber-200 bg-amber-50 text-[11px] font-medium text-amber-800"
                                    >
                                        Repair request (Technical Report applies)
                                    </Badge>
                                )}
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                {categories.map((category) => (
                                    <div
                                        key={category.id}
                                        className="rounded-xl border border-slate-200 bg-slate-50/50 p-4"
                                    >
                                        <h3 className="text-xs font-bold tracking-wide text-ustp-navy uppercase">
                                            {category.name}
                                        </h3>
                                        {category.description && (
                                            <p className="mt-0.5 text-[11px] text-slate-500">
                                                {category.description}
                                            </p>
                                        )}

                                        <div className="mt-3 space-y-2.5">
                                            {(category.service_types ?? []).map(
                                                (serviceType) => {
                                                    const selectedLine =
                                                        data.services.find(
                                                            (line) =>
                                                                line.service_type_id ===
                                                                serviceType.id,
                                                        );
                                                    const checked = Boolean(
                                                        selectedLine,
                                                    );
                                                    const checkboxId = `service-type-${serviceType.id}`;

                                                    return (
                                                        <div
                                                            key={serviceType.id}
                                                            className={`rounded-lg border p-2.5 transition-colors ${
                                                                checked
                                                                    ? 'border-ustp-navy/30 bg-white shadow-xs'
                                                                    : 'border-slate-200/80 bg-white/70'
                                                            }`}
                                                        >
                                                            <div className="flex items-start gap-2.5">
                                                                <Checkbox
                                                                    id={
                                                                        checkboxId
                                                                    }
                                                                    checked={
                                                                        checked
                                                                    }
                                                                    onCheckedChange={() =>
                                                                        toggleServiceType(
                                                                            serviceType.id,
                                                                        )
                                                                    }
                                                                    className="mt-0.5"
                                                                />
                                                                <div className="min-w-0 flex-1">
                                                                    <Label
                                                                        htmlFor={
                                                                            checkboxId
                                                                        }
                                                                        className="cursor-pointer text-xs font-semibold text-slate-800"
                                                                    >
                                                                        {
                                                                            serviceType.name
                                                                        }
                                                                    </Label>
                                                                    {serviceType.default_action && (
                                                                        <p className="text-[11px] text-slate-400">
                                                                            Default:{' '}
                                                                            {
                                                                                serviceType.default_action
                                                                            }
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            </div>

                                                            {selectedLine && (
                                                                <div className="mt-2.5 grid gap-2 border-t border-slate-100 pt-2.5 sm:grid-cols-3">
                                                                    <div className="sm:col-span-2">
                                                                        <Label className="text-[10px] text-slate-500">
                                                                            Action Requested
                                                                        </Label>
                                                                        <Input
                                                                            value={
                                                                                selectedLine.action_requested
                                                                            }
                                                                            onChange={(
                                                                                e,
                                                                            ) =>
                                                                                updateServiceLine(
                                                                                    serviceType.id,
                                                                                    {
                                                                                        action_requested:
                                                                                            e
                                                                                                .target
                                                                                                .value,
                                                                                    },
                                                                                )
                                                                            }
                                                                            placeholder="Action requested"
                                                                            className="mt-1 h-8 border-slate-200 text-xs"
                                                                        />
                                                                    </div>
                                                                    <div>
                                                                        <Label className="text-[10px] text-slate-500">
                                                                            Qty / Units
                                                                        </Label>
                                                                        <Input
                                                                            type="number"
                                                                            min={
                                                                                1
                                                                            }
                                                                            max={
                                                                                500
                                                                            }
                                                                            value={
                                                                                selectedLine.quantity
                                                                            }
                                                                            onChange={(
                                                                                e,
                                                                            ) =>
                                                                                updateServiceLine(
                                                                                    serviceType.id,
                                                                                    {
                                                                                        quantity:
                                                                                            Math.max(
                                                                                                1,
                                                                                                Number(
                                                                                                    e
                                                                                                        .target
                                                                                                        .value,
                                                                                                ) ||
                                                                                                    1,
                                                                                            ),
                                                                                    },
                                                                                )
                                                                            }
                                                                            className="mt-1 h-8 border-slate-200 text-xs"
                                                                        />
                                                                    </div>
                                                                    {serviceType.name.toLowerCase() ===
                                                                        'others' && (
                                                                        <div className="sm:col-span-3">
                                                                            <Label className="text-[10px] text-slate-500">
                                                                                Please Specify
                                                                            </Label>
                                                                            <Input
                                                                                value={
                                                                                    selectedLine.other_specification
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateServiceLine(
                                                                                        serviceType.id,
                                                                                        {
                                                                                            other_specification:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                placeholder="Specify service or equipment type"
                                                                                className="mt-1 h-8 border-slate-200 text-xs"
                                                                            />
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <InputError
                                message={errors.services}
                                className="mt-3"
                            />
                        </section>

                        {/* Problem Description & Impact Flags */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <h2 className="text-sm font-semibold text-ustp-navy">
                                Problem Description & Impact
                            </h2>
                            <p className="mt-0.5 text-xs text-slate-500">
                                Describe the issue clearly so the ICT Coordinator can prioritize accurately under DPM Note 2.1.
                            </p>

                            <div className="mt-4 space-y-4">
                                <div>
                                    <Label
                                        htmlFor="problem_description"
                                        className="text-xs font-medium text-slate-700"
                                    >
                                        Nature of Request / Problem Description{' '}
                                        <span className="text-rose-500">*</span>
                                    </Label>
                                    <Textarea
                                        id="problem_description"
                                        rows={4}
                                        value={data.problem_description}
                                        onChange={(e) =>
                                            setData(
                                                'problem_description',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Include symptoms, error messages, affected users, and whether equipment is non-operational..."
                                        className={`mt-1.5 ${fieldClass}`}
                                    />
                                    <InputError
                                        message={errors.problem_description}
                                        className="mt-1"
                                    />
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label
                                        htmlFor="affects_entire_department"
                                        className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs hover:border-slate-300"
                                    >
                                        <Checkbox
                                            id="affects_entire_department"
                                            checked={
                                                data.affects_entire_department
                                            }
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'affects_entire_department',
                                                    checked === true,
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span>
                                            <span className="block font-semibold text-slate-800">
                                                Affects entire department / shared office resource
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-slate-500">
                                                Used under DPM Note 2.1.a for department-wide network or shared printer outages.
                                            </span>
                                        </span>
                                    </label>

                                    <label
                                        htmlFor="is_urgent"
                                        className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs hover:border-slate-300"
                                    >
                                        <Checkbox
                                            id="is_urgent"
                                            checked={data.is_urgent}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'is_urgent',
                                                    checked === true,
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span>
                                            <span className="block font-semibold text-slate-800">
                                                Flag as urgent request
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-slate-500">
                                                Subject to official ICT Coordinator evaluation under DPM Note 2.
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </section>

                        {/* Affected Inventory Equipment (Non-Students) */}
                        {!isStudent && (
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-4">
                                    <div className="flex size-9 items-center justify-center rounded-xl bg-ustp-navy/5 text-ustp-navy">
                                        <Laptop className="size-4" />
                                    </div>
                                    <div>
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Affected Equipment (Inventory Link)
                                        </h2>
                                        <p className="text-xs text-slate-500">
                                            Optional. Link one or more existing USTP ICT Inventory units if this request involves specific hardware.
                                        </p>
                                    </div>
                                </div>

                                <InventoryAssetPicker
                                    inventoryItems={inventoryItems}
                                    value={data.items}
                                    onChange={(nextItems) =>
                                        setData('items', nextItems)
                                    }
                                />
                            </section>
                        )}

                        {/* Remote Support Consent (DPM Note 3.5) */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div className="mb-3 flex items-center gap-2.5">
                                <div className="flex size-9 items-center justify-center rounded-xl bg-ustp-navy/5 text-ustp-navy">
                                    <ShieldCheck className="size-4" />
                                </div>
                                <div>
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Remote Support Option (DPM Note 3.5)
                                    </h2>
                                    <p className="text-xs text-slate-500">
                                        Remote control support tools require your explicit permission and can be changed later on the request detail page.
                                    </p>
                                </div>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <label
                                    htmlFor="remote_support_requested"
                                    className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs"
                                >
                                    <Checkbox
                                        id="remote_support_requested"
                                        checked={data.remote_support_requested}
                                        onCheckedChange={(checked) => {
                                            const enabled = checked === true;

                                            setData((prev) => ({
                                                ...prev,
                                                remote_support_requested:
                                                    enabled,
                                                remote_support_permitted:
                                                    enabled
                                                        ? prev.remote_support_permitted
                                                        : false,
                                            }));
                                        }}
                                        className="mt-0.5"
                                    />
                                    <span>
                                        <span className="block font-semibold text-slate-800">
                                            Request remote troubleshooting support
                                        </span>
                                        <span className="mt-0.5 block text-[11px] text-slate-500">
                                            Helpful for software, driver, E-mail, or Microsoft 365 assistance.
                                        </span>
                                    </span>
                                </label>

                                <label
                                    htmlFor="remote_support_permitted"
                                    className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs"
                                >
                                    <Checkbox
                                        id="remote_support_permitted"
                                        checked={data.remote_support_permitted}
                                        onCheckedChange={(checked) => {
                                            const permitted = checked === true;

                                            setData((prev) => ({
                                                ...prev,
                                                remote_support_permitted:
                                                    permitted,
                                                remote_support_requested:
                                                    permitted
                                                        ? true
                                                        : prev.remote_support_requested,
                                            }));
                                        }}
                                        className="mt-0.5"
                                    />
                                    <span>
                                        <span className="block font-semibold text-slate-800">
                                            Grant explicit remote control access permission
                                        </span>
                                        <span className="mt-0.5 block text-[11px] text-slate-500">
                                            Only enable this if you authorize assigned ICT staff to use remote control tools (DPM Note 3.5).
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </section>

                        {/* Supporting Attachments */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div className="mb-3 flex items-center gap-2.5">
                                <div className="flex size-9 items-center justify-center rounded-xl bg-ustp-navy/5 text-ustp-navy">
                                    <FileUp className="size-4" />
                                </div>
                                <div>
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Supporting Attachments
                                    </h2>
                                    <p className="text-xs text-slate-500">
                                        Optional screenshots, photos, or error logs (max {MAX_ATTACHMENTS} files, 5 MB each: PDF, JPG, PNG, WEBP, DOC, DOCX, TXT, LOG).
                                    </p>
                                </div>
                            </div>

                            <Input
                                id="attachments"
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.log"
                                onChange={(e) => {
                                    handleAttachmentChange(e.target.files);
                                    e.target.value = '';
                                }}
                                className={fieldClass}
                            />

                            {attachmentNotice && (
                                <p
                                    role="alert"
                                    className="mt-2 text-xs font-medium text-rose-600"
                                >
                                    {attachmentNotice}
                                </p>
                            )}
                            <InputError
                                message={errors.attachments}
                                className="mt-2"
                            />

                            {data.attachments.length > 0 && (
                                <ul className="mt-3 space-y-2">
                                    {data.attachments.map((file, index) => (
                                        <li
                                            key={`${file.name}-${index}`}
                                            className="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium text-slate-800">
                                                    {file.name}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {formatFileSize(file.size)}
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    removeAttachment(index)
                                                }
                                                aria-label={`Remove ${file.name}`}
                                                className="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        {/* SLA Note & Actions */}
                        <div className="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                            <p className="text-xs leading-5 text-slate-500">
                                Response SLA: ICT Help Desk responds within{' '}
                                <span className="font-semibold text-slate-700">
                                    {slaReference.response_hours} working hours
                                </span>{' '}
                                ({String(slaReference.work_start_hour).padStart(2, '0')}
                                :00-
                                {String(slaReference.work_end_hour).padStart(2, '0')}
                                :00, official working days).
                            </p>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    asChild
                                    type="button"
                                    variant="outline"
                                    className="border-slate-200 text-xs"
                                >
                                    <Link href="/ict-support/requests">
                                        Cancel
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-10 bg-ustp-gold px-5 text-xs font-semibold text-ustp-navy shadow-sm hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    {processing ? (
                                        <>
                                            <Spinner className="mr-2 size-4" />
                                            Submitting Request...
                                        </>
                                    ) : (
                                        <>
                                            <Send className="mr-2 size-4" />
                                            Submit Job Request
                                        </>
                                    )}
                                </Button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}
