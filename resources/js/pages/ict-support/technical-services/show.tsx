import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    ClipboardCheck,
    Download,
    FileText,
    FileUp,
    History,
    Laptop,
    Paperclip,
    PlayCircle,
    Plus,
    Printer,
    ShieldAlert,
    ShieldCheck,
    Trash2,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { BackButton } from '@/components/back-button';
import { useConfirm } from '@/components/confirm-provider';
import FormErrorSummary from '@/components/form-error-summary';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { TechnicalReportForm } from '@/components/ict-support/TechnicalReportForm';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import {
    formatDateTime,
    formatFileSize,
    formatStatusLabel,
} from '@/lib/ict-support';
import type {
    InventoryAssetOption,
    JobRequestAttachmentEntry,
    JobRequestServiceLine,
    SlaReferenceConfig,
    TechnicalServiceLogItem,
    WorkspaceLinkedItem,
} from '@/types';

type Props = {
    jobRequest: {
        id: number;
        form_number: string;
        doc_code: string;
        revision_no: string;
        status: string;
        priority_level: string | null;
        priority_basis: string | null;
        is_urgent: boolean;
        affects_entire_department: boolean;
        is_repair_request: boolean;
        location: string | null;
        problem_description: string;
        requested_at: string | null;
        assigned_at: string | null;
        resolution_due_at: string | null;
        out_of_commission_since: string | null;
        needs_temp_replacement: boolean;
        remote_support_requested: boolean;
        remote_support_permitted: boolean;
        staff_findings: string | null;
        recommendation: string | null;
        completed_at: string | null;
        is_resolution_overdue: boolean;
        qualifies_for_temp_replacement: boolean;
        requester: {
            id: number;
            name: string;
            email: string;
            contact: string | null;
            department: string | null;
        } | null;
        campus: { name: string } | null;
        assigned_staff: {
            id: number;
            name: string;
            expertise: string | null;
        } | null;
        replacement_item: {
            id: number;
            property_no: string;
            item_name: string;
        } | null;
        services: JobRequestServiceLine[];
        items: WorkspaceLinkedItem[];
        attachments: JobRequestAttachmentEntry[];
        logs: TechnicalServiceLogItem[];
        technical_reports: {
            id: number;
            report_number: string;
            repair_outcome: string;
            approval_status: string;
            revision_no: number;
            diagnostic_summary: string;
            recommendation: string;
            approver_remarks: string | null;
            submitted_by_name: string;
            approver_name: string | null;
            submitted_at: string | null;
            reviewed_at: string | null;
        }[];
    };
    availableInventory: InventoryAssetOption[];
    replacementCandidates: InventoryAssetOption[];
    serviceOutcomes: string[];
    repairOutcomes: string[];
    slaReference: SlaReferenceConfig;
    can: {
        startService: boolean;
        logService: boolean;
        updateEquipment: boolean;
        issueReplacement: boolean;
        completeTask: boolean;
        submitTechnicalReport: boolean;
        close: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

const NONE_VALUE = '__none__';

export default function TechnicalServiceShow({
    jobRequest,
    availableInventory,
    replacementCandidates,
    serviceOutcomes,
    repairOutcomes,
    slaReference,
    can,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const confirm = useConfirm();

    const [accepting, setAccepting] = useState(false);
    const [showReportForm, setShowReportForm] = useState(false);
    const [conditionTarget, setConditionTarget] =
        useState<WorkspaceLinkedItem | null>(null);

    const logForm = useForm({
        service_performed_at: '',
        inventory_item_id: jobRequest.items[0]
            ? String(jobRequest.items[0].inventory_item_id)
            : '',
        diagnosis: '',
        staff_findings: '',
        troubleshooting_steps: '',
        actions_taken: '',
        parts_used: '',
        condition_before: '',
        condition_after: '',
        service_outcome: 'ongoing',
        recommendation: '',
        remote_tool_used: '',
        out_of_commission_since: jobRequest.out_of_commission_since ?? '',
        estimated_downtime_days: '',
        mark_completed: false,
        attachments: [] as File[],
    });

    const completeForm = useForm({
        staff_findings: jobRequest.staff_findings ?? '',
        recommendation: jobRequest.recommendation ?? '',
    });

    const linkEquipmentForm = useForm({
        inventory_item_id: '',
        reported_issue: '',
    });

    const conditionForm = useForm({
        condition: '',
        reason: '',
    });

    const replacementForm = useForm({
        replacement_inventory_item_id: '',
        remarks: '',
    });

    const linkedItemIds = new Set(
        jobRequest.items.map((row) => row.inventory_item_id),
    );
    const unlinkedInventory = availableInventory.filter(
        (item) => !linkedItemIds.has(item.id),
    );

    async function handleAcceptService() {
        const accepted = await confirm({
            title: 'Accept and start technical service?',
            description: `Move ${jobRequest.form_number} into In Progress so you can record troubleshooting, inventory updates, and completion?`,
            confirmLabel: 'Accept & Start',
        });

        if (!accepted) {
            return;
        }

        router.post(
            `/ict-support/technical-services/${jobRequest.id}/accept`,
            {},
            {
                preserveScroll: true,
                onStart: () => setAccepting(true),
                onFinish: () => setAccepting(false),
                onSuccess: () => {
                    toast.success('Request accepted. Service started.');
                },
            },
        );
    }

    function handleLogSubmit(e: React.FormEvent) {
        e.preventDefault();

        logForm.transform((formData) => ({
            ...formData,
            inventory_item_id: formData.inventory_item_id
                ? Number(formData.inventory_item_id)
                : null,
            condition_before: formData.condition_before || null,
            condition_after: formData.condition_after || null,
            mark_completed: formData.mark_completed ? 1 : 0,
        }));

        logForm.post(`/ict-support/technical-services/${jobRequest.id}/logs`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                logForm.reset(
                    'diagnosis',
                    'staff_findings',
                    'troubleshooting_steps',
                    'actions_taken',
                    'parts_used',
                    'condition_before',
                    'condition_after',
                    'recommendation',
                    'remote_tool_used',
                    'mark_completed',
                    'attachments',
                );
                toast.success('Technical service entry recorded.');
            },
        });
    }

    async function handleCompleteSubmit(e: React.FormEvent) {
        e.preventDefault();

        const accepted = await confirm({
            title: 'Mark task completed and hand off?',
            description: `Marking ${jobRequest.form_number} completed notifies the requester to test, verify, and rate the service. Only an ICT Coordinator or Director can close the request.`,
            confirmLabel: 'Mark Completed',
        });

        if (!accepted) {
            return;
        }

        completeForm.post(
            `/ict-support/technical-services/${jobRequest.id}/complete`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Marked completed for requester verification.');
                },
            },
        );
    }

    function handleLinkEquipment(e: React.FormEvent) {
        e.preventDefault();

        linkEquipmentForm.transform((formData) => ({
            ...formData,
            inventory_item_id: formData.inventory_item_id
                ? Number(formData.inventory_item_id)
                : null,
        }));

        linkEquipmentForm.post(
            `/ict-support/technical-services/${jobRequest.id}/equipment`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    linkEquipmentForm.reset();
                    toast.success('Equipment linked to job request.');
                },
            },
        );
    }

    function openConditionModal(itemRow: WorkspaceLinkedItem) {
        setConditionTarget(itemRow);
        conditionForm.clearErrors();
        conditionForm.setData({
            condition: itemRow.allowed_transitions[0] ?? '',
            reason: '',
        });
    }

    function handleConditionUpdate(e: React.FormEvent) {
        e.preventDefault();

        if (!conditionTarget?.inventory_item) {
            return;
        }

        conditionForm.patch(
            `/ict-support/technical-services/${jobRequest.id}/equipment/${conditionTarget.inventory_item.id}/condition`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setConditionTarget(null);
                    conditionForm.reset();
                    toast.success('Equipment condition updated and audited.');
                },
            },
        );
    }

    function handleReplacementIssue(e: React.FormEvent) {
        e.preventDefault();

        replacementForm.transform((formData) => ({
            ...formData,
            replacement_inventory_item_id:
                formData.replacement_inventory_item_id
                    ? Number(formData.replacement_inventory_item_id)
                    : null,
        }));

        replacementForm.post(
            `/ict-support/technical-services/${jobRequest.id}/replacement`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    replacementForm.reset();
                    toast.success('Temporary replacement unit issued.');
                },
            },
        );
    }

    return (
        <>
            <Head title={`Service Workspace - ${jobRequest.form_number}`} />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <BackButton href="/ict-support/technical-services" />
                        <div className="flex flex-wrap items-center gap-2">
                            <WorkflowStatusBadge status={jobRequest.status} />
                            <PriorityBadge
                                priority={jobRequest.priority_level}
                            />
                            {jobRequest.is_repair_request && (
                                <Badge
                                    variant="outline"
                                    className="border-amber-300 bg-amber-50 text-[11px] text-amber-800"
                                >
                                    Repair Request (Note 4.3)
                                </Badge>
                            )}
                        </div>
                    </div>

                    <PageHeader
                        title={`Technical Workspace: ${jobRequest.form_number}`}
                        description={`Requestor: ${jobRequest.requester?.name ?? 'N/A'} | Assigned ${formatDateTime(jobRequest.assigned_at)}`}
                        icon={Wrench}
                        actions={
                            <div className="flex flex-wrap gap-2">
                                {can.startService && (
                                    <Button
                                        type="button"
                                        disabled={accepting}
                                        onClick={handleAcceptService}
                                        className="h-9 bg-ustp-gold px-4 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                    >
                                        {accepting ? (
                                            <Spinner className="mr-1.5 size-3.5" />
                                        ) : (
                                            <PlayCircle className="mr-1.5 size-4" />
                                        )}
                                        Accept & Start Servicing
                                    </Button>
                                )}
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-9 border-slate-200 bg-white text-xs"
                                >
                                    <a
                                        href={`/ict-support/requests/${jobRequest.id}/print`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <Printer className="mr-1.5 size-3.5" />
                                        Print Form
                                    </a>
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-9 border-slate-200 bg-white text-xs"
                                >
                                    <Link
                                        href={`/ict-support/requests/${jobRequest.id}`}
                                    >
                                        Request Overview
                                        <ArrowUpRight className="ml-1 size-3.5" />
                                    </Link>
                                </Button>
                            </div>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    <div className="grid gap-6 lg:grid-cols-12">
                        {/* Left 8 Columns: Forms, History, Equipment */}
                        <div className="space-y-6 lg:col-span-8">
                            {/* Reported Problem & Requestor Summary */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-sm font-semibold text-ustp-navy">
                                    Reported Issue & Request Details
                                </h2>
                                <p className="mt-2 rounded-xl border border-slate-100 bg-slate-50 p-3.5 text-xs leading-5 whitespace-pre-wrap text-slate-700">
                                    {jobRequest.problem_description}
                                </p>
                                <div className="mt-3 flex flex-wrap gap-1.5">
                                    {jobRequest.services.map((svc) => (
                                        <Badge
                                            key={svc.id}
                                            variant="outline"
                                            className="border-slate-200 bg-slate-50 text-[11px]"
                                        >
                                            {svc.category_name}:{' '}
                                            {svc.service_type_name} (
                                            {svc.action_requested ?? 'Standard'}{' '}
                                            x{svc.quantity})
                                        </Badge>
                                    ))}
                                </div>
                                {jobRequest.attachments.length > 0 && (
                                    <div className="mt-3 border-t border-slate-100 pt-3">
                                        <p className="mb-1.5 flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 uppercase">
                                            <Paperclip className="size-3.5" />
                                            Request Attachments
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {jobRequest.attachments.map(
                                                (att) => (
                                                    <a
                                                        key={att.id}
                                                        href={att.download_url}
                                                        className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-ustp-navy hover:bg-slate-100"
                                                    >
                                                        <Download className="size-3" />
                                                        {att.original_name}
                                                    </a>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                )}
                            </section>

                            {/* Equipment & Inventory Integration */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="mb-4 flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                    <div className="flex items-center gap-2">
                                        <Laptop className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Affected Equipment & Inventory Integration
                                        </h2>
                                    </div>
                                    <span className="text-[11px] text-slate-400">
                                        Valid transitions: working / defective / under repair
                                    </span>
                                </div>

                                {jobRequest.items.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-500">
                                        No inventory equipment linked to this job request yet.
                                    </p>
                                ) : (
                                    <div className="space-y-3">
                                        {jobRequest.items.map((itemRow) => {
                                            const inv = itemRow.inventory_item;

                                            return (
                                                <div
                                                    key={itemRow.id}
                                                    className="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs"
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div>
                                                            <p className="font-semibold text-slate-800">
                                                                {inv?.item_name ??
                                                                    `Item #${itemRow.inventory_item_id}`}
                                                            </p>
                                                            <p className="mt-0.5 text-[11px] text-slate-500">
                                                                Property No:{' '}
                                                                {inv?.property_no ??
                                                                    'N/A'}
                                                                {inv?.brand ||
                                                                inv?.model
                                                                    ? ` | ${inv?.brand ?? ''} ${inv?.model ?? ''}`
                                                                    : ''}
                                                                {inv?.serial_no
                                                                    ? ` | SN: ${inv.serial_no}`
                                                                    : ''}
                                                            </p>
                                                            {itemRow.reported_issue && (
                                                                <p className="mt-1 text-slate-600">
                                                                    Issue:{' '}
                                                                    {
                                                                        itemRow.reported_issue
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-2">
                                                            {inv && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="border-slate-300 bg-white font-semibold capitalize"
                                                                >
                                                                    {formatStatusLabel(
                                                                        inv.condition,
                                                                    )}
                                                                </Badge>
                                                            )}
                                                            {can.updateEquipment &&
                                                                inv &&
                                                                itemRow
                                                                    .allowed_transitions
                                                                    .length >
                                                                    0 && (
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            openConditionModal(
                                                                                itemRow,
                                                                            )
                                                                        }
                                                                        className="h-7 border-ustp-navy/30 bg-white px-2.5 text-[11px] font-medium text-ustp-navy hover:bg-ustp-navy/5"
                                                                    >
                                                                        Update Condition
                                                                    </Button>
                                                                )}
                                                        </div>
                                                    </div>

                                                    {itemRow.defective_records
                                                        .length > 0 && (
                                                        <div className="mt-2.5 border-t border-slate-200/70 pt-2 text-[11px] text-slate-600">
                                                            <p className="font-semibold text-slate-700">
                                                                Linked Defective Records:
                                                            </p>
                                                            <ul className="mt-1 space-y-1">
                                                                {itemRow.defective_records.map(
                                                                    (rec) => (
                                                                        <li
                                                                            key={
                                                                                rec.id
                                                                            }
                                                                            className="flex flex-wrap items-center justify-between gap-2"
                                                                        >
                                                                            <span>
                                                                                {
                                                                                    rec.damage_description
                                                                                }
                                                                            </span>
                                                                            <Badge
                                                                                variant="outline"
                                                                                className="bg-white text-[10px] capitalize"
                                                                            >
                                                                                {formatStatusLabel(
                                                                                    rec.repair_status,
                                                                                )}
                                                                            </Badge>
                                                                        </li>
                                                                    ),
                                                                )}
                                                            </ul>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}

                                {/* Link Additional Inventory Item */}
                                {can.updateEquipment &&
                                    unlinkedInventory.length > 0 && (
                                        <form
                                            onSubmit={handleLinkEquipment}
                                            className="mt-4 grid gap-2.5 border-t border-slate-100 pt-4 sm:grid-cols-12 sm:items-end"
                                        >
                                            <div className="sm:col-span-5">
                                                <Label className="text-[11px] text-slate-600">
                                                    Link Active Inventory Equipment
                                                </Label>
                                                <Select
                                                    value={
                                                        linkEquipmentForm.data
                                                            .inventory_item_id ||
                                                        NONE_VALUE
                                                    }
                                                    onValueChange={(val) =>
                                                        linkEquipmentForm.setData(
                                                            'inventory_item_id',
                                                            val === NONE_VALUE
                                                                ? ''
                                                                : val,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 border-slate-300 text-xs">
                                                        <SelectValue placeholder="Select asset..." />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={NONE_VALUE}
                                                        >
                                                            Select equipment...
                                                        </SelectItem>
                                                        {unlinkedInventory.map(
                                                            (inv) => (
                                                                <SelectItem
                                                                    key={inv.id}
                                                                    value={String(
                                                                        inv.id,
                                                                    )}
                                                                >
                                                                    {
                                                                        inv.item_name
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        inv.property_no
                                                                    }
                                                                    ) -{' '}
                                                                    {formatStatusLabel(
                                                                        inv.condition,
                                                                    )}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div className="sm:col-span-5">
                                                <Label className="text-[11px] text-slate-600">
                                                    Observed Equipment Issue
                                                </Label>
                                                <Input
                                                    value={
                                                        linkEquipmentForm.data
                                                            .reported_issue
                                                    }
                                                    onChange={(e) =>
                                                        linkEquipmentForm.setData(
                                                            'reported_issue',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Optional diagnostic note..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div className="sm:col-span-2">
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        linkEquipmentForm.processing ||
                                                        !linkEquipmentForm.data
                                                            .inventory_item_id
                                                    }
                                                    className="h-9 w-full bg-ustp-navy text-xs text-white hover:bg-ustp-navy-light"
                                                >
                                                    <Plus className="mr-1 size-3.5" />
                                                    Link
                                                </Button>
                                            </div>
                                        </form>
                                    )}
                            </section>

                            {/* Add Technical Service Record */}
                            {can.logService && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                    <div className="mb-4 border-b border-slate-100 pb-3">
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Record Technical Service Activity
                                        </h2>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Appends an immutable chronological service entry without overwriting prior technician logs.
                                        </p>
                                    </div>

                                    <form
                                        onSubmit={handleLogSubmit}
                                        className="space-y-4"
                                    >
                                        <FormErrorSummary
                                            errors={
                                                logForm.errors as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            }
                                        />

                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div>
                                                <Label
                                                    htmlFor="service_performed_at"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Date & Time of Service
                                                </Label>
                                                <Input
                                                    id="service_performed_at"
                                                    type="datetime-local"
                                                    value={
                                                        logForm.data
                                                            .service_performed_at
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'service_performed_at',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="log_inventory_item_id"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Serviced Equipment
                                                </Label>
                                                <Select
                                                    value={
                                                        logForm.data
                                                            .inventory_item_id ||
                                                        NONE_VALUE
                                                    }
                                                    onValueChange={(val) =>
                                                        logForm.setData(
                                                            'inventory_item_id',
                                                            val === NONE_VALUE
                                                                ? ''
                                                                : val,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="log_inventory_item_id"
                                                        className="mt-1 border-slate-300 text-xs"
                                                    >
                                                        <SelectValue placeholder="Optional asset" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={NONE_VALUE}
                                                        >
                                                            General / None
                                                        </SelectItem>
                                                        {jobRequest.items.map(
                                                            (row) => (
                                                                <SelectItem
                                                                    key={row.id}
                                                                    value={String(
                                                                        row.inventory_item_id,
                                                                    )}
                                                                >
                                                                    {row
                                                                        .inventory_item
                                                                        ?.item_name ??
                                                                        'Asset'}{' '}
                                                                    (
                                                                    {row
                                                                        .inventory_item
                                                                        ?.property_no ??
                                                                        row.inventory_item_id}
                                                                    )
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="service_outcome"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Service Outcome
                                                </Label>
                                                <Select
                                                    value={
                                                        logForm.data
                                                            .service_outcome
                                                    }
                                                    onValueChange={(val) =>
                                                        logForm.setData(
                                                            'service_outcome',
                                                            val,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="service_outcome"
                                                        className="mt-1 border-slate-300 text-xs"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {serviceOutcomes.map(
                                                            (o) => (
                                                                <SelectItem
                                                                    key={o}
                                                                    value={o}
                                                                >
                                                                    {formatStatusLabel(
                                                                        o,
                                                                    )}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        </div>

                                        <div>
                                            <Label
                                                htmlFor="staff_findings"
                                                className="text-xs font-medium text-slate-700"
                                            >
                                                Findings & Observations (FM-USTP-ICT-001){' '}
                                                <span className="text-rose-500">
                                                    *
                                                </span>
                                            </Label>
                                            <Textarea
                                                id="staff_findings"
                                                rows={3}
                                                value={
                                                    logForm.data.staff_findings
                                                }
                                                onChange={(e) =>
                                                    logForm.setData(
                                                        'staff_findings',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Document technical findings and observations..."
                                                className="mt-1 border-slate-300 text-xs"
                                            />
                                            <InputError
                                                message={
                                                    logForm.errors
                                                        .staff_findings
                                                }
                                                className="mt-1"
                                            />
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <Label
                                                    htmlFor="diagnosis"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Problem Diagnosis
                                                </Label>
                                                <Textarea
                                                    id="diagnosis"
                                                    rows={2}
                                                    value={
                                                        logForm.data.diagnosis
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'diagnosis',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Root cause identified..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="troubleshooting_steps"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Troubleshooting Steps
                                                </Label>
                                                <Textarea
                                                    id="troubleshooting_steps"
                                                    rows={2}
                                                    value={
                                                        logForm.data
                                                            .troubleshooting_steps
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'troubleshooting_steps',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Checks and diagnostics executed..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="actions_taken"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Repair / Corrective Actions
                                                </Label>
                                                <Textarea
                                                    id="actions_taken"
                                                    rows={2}
                                                    value={
                                                        logForm.data
                                                            .actions_taken
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'actions_taken',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Corrective steps applied..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="parts_used"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Parts / Materials Used (Descriptive)
                                                </Label>
                                                <Textarea
                                                    id="parts_used"
                                                    rows={2}
                                                    value={
                                                        logForm.data.parts_used
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'parts_used',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="List replacement cables, thermal compound, etc..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div>
                                                <Label className="text-xs font-medium text-slate-700">
                                                    Condition Before Service
                                                </Label>
                                                <Select
                                                    value={
                                                        logForm.data
                                                            .condition_before ||
                                                        NONE_VALUE
                                                    }
                                                    onValueChange={(val) =>
                                                        logForm.setData(
                                                            'condition_before',
                                                            val === NONE_VALUE
                                                                ? ''
                                                                : val,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 border-slate-300 text-xs">
                                                        <SelectValue placeholder="Optional" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={NONE_VALUE}
                                                        >
                                                            Not Specified
                                                        </SelectItem>
                                                        <SelectItem value="working">
                                                            Working
                                                        </SelectItem>
                                                        <SelectItem value="defective">
                                                            Defective
                                                        </SelectItem>
                                                        <SelectItem value="under_repair">
                                                            Under Repair
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div>
                                                <Label className="text-xs font-medium text-slate-700">
                                                    Condition After Service
                                                </Label>
                                                <Select
                                                    value={
                                                        logForm.data
                                                            .condition_after ||
                                                        NONE_VALUE
                                                    }
                                                    onValueChange={(val) =>
                                                        logForm.setData(
                                                            'condition_after',
                                                            val === NONE_VALUE
                                                                ? ''
                                                                : val,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 border-slate-300 text-xs">
                                                        <SelectValue placeholder="Optional" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={NONE_VALUE}
                                                        >
                                                            Not Specified
                                                        </SelectItem>
                                                        <SelectItem value="working">
                                                            Working
                                                        </SelectItem>
                                                        <SelectItem value="defective">
                                                            Defective
                                                        </SelectItem>
                                                        <SelectItem value="under_repair">
                                                            Under Repair
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="remote_tool_used"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Remote Support Tool (DPM Note 3.5)
                                                </Label>
                                                <Input
                                                    id="remote_tool_used"
                                                    disabled={
                                                        !jobRequest.remote_support_permitted
                                                    }
                                                    value={
                                                        logForm.data
                                                            .remote_tool_used
                                                    }
                                                    onChange={(e) =>
                                                        logForm.setData(
                                                            'remote_tool_used',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder={
                                                        jobRequest.remote_support_permitted
                                                            ? 'e.g. AnyDesk / TeamViewer'
                                                            : 'Requires requester consent'
                                                    }
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>
                                        </div>

                                        <div>
                                            <Label
                                                htmlFor="log_recommendation"
                                                className="text-xs font-medium text-slate-700"
                                            >
                                                Recommendations & Technician Remarks
                                            </Label>
                                            <Textarea
                                                id="log_recommendation"
                                                rows={2}
                                                value={
                                                    logForm.data.recommendation
                                                }
                                                onChange={(e) =>
                                                    logForm.setData(
                                                        'recommendation',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Preventive advice or follow-up recommendation..."
                                                className="mt-1 border-slate-300 text-xs"
                                            />
                                        </div>

                                        <div>
                                            <Label
                                                htmlFor="service_attachments"
                                                className="flex items-center gap-1.5 text-xs font-medium text-slate-700"
                                            >
                                                <FileUp className="size-3.5 text-ustp-navy" />
                                                Supporting Photos / Service Attachments
                                            </Label>
                                            <Input
                                                id="service_attachments"
                                                type="file"
                                                multiple
                                                accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.log"
                                                onChange={(e) => {
                                                    const files =
                                                        e.target.files;

                                                    if (files) {
                                                        logForm.setData(
                                                            'attachments',
                                                            [
                                                                ...logForm.data
                                                                    .attachments,
                                                                ...Array.from(
                                                                    files,
                                                                ),
                                                            ].slice(0, 5),
                                                        );
                                                    }

                                                    e.target.value = '';
                                                }}
                                                className="mt-1 border-slate-300 text-xs"
                                            />
                                            <InputError
                                                message={
                                                    logForm.errors.attachments
                                                }
                                                className="mt-1"
                                            />
                                            {logForm.data.attachments.length >
                                                0 && (
                                                <ul className="mt-2 space-y-1">
                                                    {logForm.data.attachments.map(
                                                        (file, idx) => (
                                                            <li
                                                                key={`${file.name}-${idx}`}
                                                                className="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs"
                                                            >
                                                                <span className="truncate">
                                                                    {file.name}{' '}
                                                                    (
                                                                    {formatFileSize(
                                                                        file.size,
                                                                    )}
                                                                    )
                                                                </span>
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        logForm.setData(
                                                                            'attachments',
                                                                            logForm.data.attachments.filter(
                                                                                (
                                                                                    _,
                                                                                    i,
                                                                                ) =>
                                                                                    i !==
                                                                                    idx,
                                                                            ),
                                                                        )
                                                                    }
                                                                    className="h-6 px-2 text-rose-600"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                            <label className="flex cursor-pointer items-center gap-2 text-xs text-slate-700">
                                                <Checkbox
                                                    checked={
                                                        logForm.data
                                                            .mark_completed
                                                    }
                                                    onCheckedChange={(c) =>
                                                        logForm.setData(
                                                            'mark_completed',
                                                            c === true,
                                                        )
                                                    }
                                                />
                                                <span>
                                                    Also mark work completed for requester verification
                                                </span>
                                            </label>

                                            <Button
                                                type="submit"
                                                disabled={logForm.processing}
                                                className="h-9 bg-ustp-navy px-4 text-xs font-semibold text-white hover:bg-ustp-navy-light"
                                            >
                                                {logForm.processing && (
                                                    <Spinner className="mr-1.5 size-3.5" />
                                                )}
                                                Save Service Entry
                                            </Button>
                                        </div>
                                    </form>
                                </section>
                            )}

                            {/* Technical Report Section (Repairs Only) */}
                            {jobRequest.is_repair_request && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                        <div className="flex items-center gap-2">
                                            <FileText className="size-4 text-ustp-navy" />
                                            <div>
                                                <h2 className="text-sm font-semibold text-ustp-navy">
                                                    Repair Technical Reports (DPM Note 4.3)
                                                </h2>
                                                <p className="text-xs text-slate-500">
                                                    Required for equipment repair requests after marking task completed/verified.
                                                </p>
                                            </div>
                                        </div>
                                        {can.submitTechnicalReport && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    setShowReportForm((v) => !v)
                                                }
                                                className="h-8 bg-ustp-gold text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                            >
                                                {showReportForm
                                                    ? 'Hide Report Form'
                                                    : 'New Technical Report'}
                                            </Button>
                                        )}
                                    </div>

                                    {showReportForm &&
                                        can.submitTechnicalReport && (
                                            <div className="mb-5 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                                <TechnicalReportForm
                                                    jobRequestId={jobRequest.id}
                                                    formNumber={
                                                        jobRequest.form_number
                                                    }
                                                    items={jobRequest.items.map(
                                                        (row) => ({
                                                            inventory_item_id:
                                                                row.inventory_item_id,
                                                            property_no:
                                                                row
                                                                    .inventory_item
                                                                    ?.property_no ??
                                                                null,
                                                            item_name:
                                                                row
                                                                    .inventory_item
                                                                    ?.item_name ??
                                                                null,
                                                            condition:
                                                                row
                                                                    .inventory_item
                                                                    ?.condition ??
                                                                null,
                                                        }),
                                                    )}
                                                    repairOutcomes={
                                                        repairOutcomes
                                                    }
                                                    defaultValues={{
                                                        diagnostic_summary:
                                                            jobRequest.staff_findings ??
                                                            '',
                                                        recommendation:
                                                            jobRequest.recommendation ??
                                                            '',
                                                    }}
                                                    onCancel={() =>
                                                        setShowReportForm(false)
                                                    }
                                                />
                                            </div>
                                        )}

                                    {jobRequest.technical_reports.length ===
                                    0 ? (
                                        <p className="text-xs text-slate-500">
                                            {can.submitTechnicalReport
                                                ? 'Ready for Technical Report submission.'
                                                : 'No Technical Report submitted yet. Complete service first before filing a repair report.'}
                                        </p>
                                    ) : (
                                        <div className="space-y-2.5">
                                            {jobRequest.technical_reports.map(
                                                (rep) => (
                                                    <div
                                                        key={rep.id}
                                                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs"
                                                    >
                                                        <div>
                                                            <Link
                                                                href={`/ict-support/technical-reports/${rep.id}`}
                                                                className="font-semibold text-ustp-navy hover:underline"
                                                            >
                                                                {
                                                                    rep.report_number
                                                                }{' '}
                                                                (Rev.{' '}
                                                                {
                                                                    rep.revision_no
                                                                }
                                                                )
                                                            </Link>
                                                            <p className="mt-0.5 text-[11px] text-slate-500">
                                                                By{' '}
                                                                {
                                                                    rep.submitted_by_name
                                                                }{' '}
                                                                | Outcome:{' '}
                                                                {formatStatusLabel(
                                                                    rep.repair_outcome,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <div className="flex items-center gap-2">
                                                            <WorkflowStatusBadge
                                                                status={
                                                                    rep.approval_status
                                                                }
                                                            />
                                                            <Button
                                                                asChild
                                                                variant="outline"
                                                                size="sm"
                                                                className="h-7 border-slate-200 bg-white text-[11px]"
                                                            >
                                                                <Link
                                                                    href={`/ict-support/technical-reports/${rep.id}`}
                                                                >
                                                                    View Report
                                                                </Link>
                                                            </Button>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </section>
                            )}

                            {/* Chronological Technical Service History */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <div className="mb-4 flex items-center gap-2">
                                    <History className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Technical Service & Activity History ({jobRequest.logs.length})
                                    </h2>
                                </div>

                                <ol className="space-y-3">
                                    {jobRequest.logs.map((log) => (
                                        <li
                                            key={log.id}
                                            className="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-semibold text-slate-800">
                                                        {log.actor_name}
                                                    </span>
                                                    <Badge
                                                        variant="outline"
                                                        className="border-slate-200 bg-white text-[10px] uppercase"
                                                    >
                                                        {formatStatusLabel(
                                                            log.log_type,
                                                        )}
                                                    </Badge>
                                                    {log.service_outcome && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-sky-200 bg-sky-50 text-[10px] text-sky-700"
                                                        >
                                                            {formatStatusLabel(
                                                                log.service_outcome,
                                                            )}
                                                        </Badge>
                                                    )}
                                                </div>
                                                <span className="text-[11px] text-slate-400">
                                                    {formatDateTime(
                                                        log.service_performed_at ??
                                                            log.created_at,
                                                    )}
                                                </span>
                                            </div>

                                            <p className="mt-2 leading-5 text-slate-700">
                                                {log.remarks}
                                            </p>

                                            {(log.diagnosis ||
                                                log.troubleshooting_steps ||
                                                log.actions_taken ||
                                                log.parts_used ||
                                                log.condition_before ||
                                                log.condition_after ||
                                                log.recommendations) && (
                                                <dl className="mt-3 grid gap-2 border-t border-slate-200/70 pt-2.5 sm:grid-cols-2">
                                                    {log.diagnosis && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Diagnosis
                                                            </dt>
                                                            <dd className="text-slate-700">
                                                                {log.diagnosis}
                                                            </dd>
                                                        </div>
                                                    )}
                                                    {log.troubleshooting_steps && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Troubleshooting
                                                            </dt>
                                                            <dd className="text-slate-700">
                                                                {
                                                                    log.troubleshooting_steps
                                                                }
                                                            </dd>
                                                        </div>
                                                    )}
                                                    {log.actions_taken && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Corrective Actions
                                                            </dt>
                                                            <dd className="text-slate-700">
                                                                {
                                                                    log.actions_taken
                                                                }
                                                            </dd>
                                                        </div>
                                                    )}
                                                    {log.parts_used && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Parts / Materials Used
                                                            </dt>
                                                            <dd className="text-slate-700">
                                                                {log.parts_used}
                                                            </dd>
                                                        </div>
                                                    )}
                                                    {(log.condition_before ||
                                                        log.condition_after) && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Condition Transition
                                                            </dt>
                                                            <dd className="text-slate-700 capitalize">
                                                                {log.condition_before ??
                                                                    'N/A'}{' '}
                                                                -&gt;{' '}
                                                                {log.condition_after ??
                                                                    'N/A'}
                                                            </dd>
                                                        </div>
                                                    )}
                                                    {log.recommendations && (
                                                        <div>
                                                            <dt className="text-[10px] font-semibold text-slate-400 uppercase">
                                                                Recommendations
                                                            </dt>
                                                            <dd className="text-slate-700">
                                                                {
                                                                    log.recommendations
                                                                }
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>
                                            )}

                                            {log.attachments.length > 0 && (
                                                <div className="mt-2.5 flex flex-wrap gap-1.5 border-t border-slate-200/70 pt-2">
                                                    {log.attachments.map(
                                                        (att) => (
                                                            <a
                                                                key={att.id}
                                                                href={
                                                                    att.download_url
                                                                }
                                                                className="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-ustp-navy hover:bg-slate-50"
                                                            >
                                                                <Download className="size-3" />
                                                                {
                                                                    att.original_name
                                                                }
                                                            </a>
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            </section>
                        </div>

                        {/* Right 4 Columns: Completion Handoff, Replacement, Remote Status */}
                        <div className="space-y-6 lg:col-span-4">
                            {/* Service Completion & Handoff */}
                            {can.completeTask && (
                                <section className="rounded-2xl border border-ustp-navy/20 bg-white p-5 shadow-sm">
                                    <div className="flex items-center gap-2">
                                        <ClipboardCheck className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Complete & Hand Off (DPM Note 3 / 4)
                                        </h2>
                                    </div>
                                    <p className="mt-1 text-xs leading-5 text-slate-500">
                                        Marks work completed and notifies the requester for testing, verification, and rating. Does not close the request.
                                    </p>

                                    <form
                                        onSubmit={handleCompleteSubmit}
                                        className="mt-3 space-y-3"
                                    >
                                        <div>
                                            <Label
                                                htmlFor="complete_findings"
                                                className="text-xs font-medium text-slate-700"
                                            >
                                                Final Service Findings{' '}
                                                <span className="text-rose-500">
                                                    *
                                                </span>
                                            </Label>
                                            <Textarea
                                                id="complete_findings"
                                                rows={3}
                                                value={
                                                    completeForm.data
                                                        .staff_findings
                                                }
                                                onChange={(e) =>
                                                    completeForm.setData(
                                                        'staff_findings',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Final summary of resolved issue..."
                                                className="mt-1 border-slate-300 text-xs"
                                            />
                                            <InputError
                                                message={
                                                    completeForm.errors
                                                        .staff_findings
                                                }
                                                className="mt-1"
                                            />
                                        </div>

                                        <div>
                                            <Label
                                                htmlFor="complete_recommendation"
                                                className="text-xs font-medium text-slate-700"
                                            >
                                                Final Recommendation
                                            </Label>
                                            <Textarea
                                                id="complete_recommendation"
                                                rows={2}
                                                value={
                                                    completeForm.data
                                                        .recommendation
                                                }
                                                onChange={(e) =>
                                                    completeForm.setData(
                                                        'recommendation',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Optional preventive notes..."
                                                className="mt-1 border-slate-300 text-xs"
                                            />
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={completeForm.processing}
                                            className="h-9 w-full bg-ustp-gold text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                        >
                                            <CheckCircle2 className="mr-1.5 size-4" />
                                            Mark Task Completed
                                        </Button>
                                    </form>
                                </section>
                            )}

                            {!can.close &&
                                jobRequest.status === 'completed' && (
                                    <div className="rounded-2xl border border-teal-200 bg-teal-50 p-4 text-xs text-teal-900">
                                        <p className="font-semibold">
                                            Handed Off for Verification
                                        </p>
                                        <p className="mt-1 leading-5">
                                            Work is marked completed and awaits requester verification/feedback. Only an ICT Coordinator or Director may close the request after verification (and repair approval if applicable).
                                        </p>
                                    </div>
                                )}

                            {/* Remote Support Consent Status */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="flex items-center gap-2">
                                    {jobRequest.remote_support_permitted ? (
                                        <ShieldCheck className="size-4 text-emerald-600" />
                                    ) : (
                                        <ShieldAlert className="size-4 text-amber-600" />
                                    )}
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Remote Control Consent (Note 3.5)
                                    </h2>
                                </div>
                                <p className="mt-2 text-xs leading-5 text-slate-600">
                                    {jobRequest.remote_support_permitted
                                        ? 'Requester has explicitly granted permission for remote control support.'
                                        : 'Remote support consent has not been granted by the requester. Remote session logging is blocked.'}
                                </p>
                            </section>

                            {/* Temporary Replacement (Note 2.1.e) */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-sm font-semibold text-ustp-navy">
                                    Temporary Replacement (Note 2.1.e)
                                </h2>
                                {jobRequest.replacement_item ? (
                                    <div className="mt-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900">
                                        <p className="font-semibold">
                                            Issued:{' '}
                                            {
                                                jobRequest.replacement_item
                                                    .item_name
                                            }
                                        </p>
                                        <p className="text-[11px]">
                                            Property No:{' '}
                                            {
                                                jobRequest.replacement_item
                                                    .property_no
                                            }
                                        </p>
                                    </div>
                                ) : (
                                    <>
                                        {(jobRequest.needs_temp_replacement ||
                                            jobRequest.qualifies_for_temp_replacement) && (
                                            <div className="mt-2 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                                <span>
                                                    Unit qualifies for temporary replacement (&gt;
                                                    {
                                                        slaReference.replacement_threshold_days
                                                    }{' '}
                                                    days out of commission).
                                                </span>
                                            </div>
                                        )}

                                        {can.issueReplacement &&
                                            replacementCandidates.length >
                                                0 && (
                                                <form
                                                    onSubmit={
                                                        handleReplacementIssue
                                                    }
                                                    className="mt-3 space-y-2.5 text-xs"
                                                >
                                                    <Select
                                                        value={
                                                            replacementForm.data
                                                                .replacement_inventory_item_id ||
                                                            NONE_VALUE
                                                        }
                                                        onValueChange={(val) =>
                                                            replacementForm.setData(
                                                                'replacement_inventory_item_id',
                                                                val ===
                                                                    NONE_VALUE
                                                                    ? ''
                                                                    : val,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger className="border-slate-300 text-xs">
                                                            <SelectValue placeholder="Select active working unit..." />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                value={
                                                                    NONE_VALUE
                                                                }
                                                            >
                                                                Select replacement unit...
                                                            </SelectItem>
                                                            {replacementCandidates.map(
                                                                (cand) => (
                                                                    <SelectItem
                                                                        key={
                                                                            cand.id
                                                                        }
                                                                        value={String(
                                                                            cand.id,
                                                                        )}
                                                                    >
                                                                        {
                                                                            cand.item_name
                                                                        }{' '}
                                                                        (
                                                                        {
                                                                            cand.property_no
                                                                        }
                                                                        )
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <Input
                                                        value={
                                                            replacementForm.data
                                                                .remarks
                                                        }
                                                        onChange={(e) =>
                                                            replacementForm.setData(
                                                                'remarks',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="Issuance remarks..."
                                                        className="border-slate-300 text-xs"
                                                    />
                                                    <Button
                                                        type="submit"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            replacementForm.processing ||
                                                            !replacementForm
                                                                .data
                                                                .replacement_inventory_item_id
                                                        }
                                                        className="w-full border-slate-200 text-xs"
                                                    >
                                                        Issue Temporary Unit
                                                    </Button>
                                                </form>
                                            )}
                                    </>
                                )}
                            </section>
                        </div>
                    </div>
                </div>
            </div>

            {/* Update Equipment Condition Dialog */}
            <Dialog
                open={conditionTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setConditionTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Update Equipment Condition</DialogTitle>
                        <DialogDescription>
                            Transition{' '}
                            {conditionTarget?.inventory_item?.item_name} (
                            {conditionTarget?.inventory_item?.property_no}) from{' '}
                            <span className="font-semibold capitalize">
                                {conditionTarget?.inventory_item?.condition.replace(
                                    '_',
                                    ' ',
                                )}
                            </span>
                            .
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleConditionUpdate} className="space-y-3">
                        <div>
                            <Label
                                htmlFor="new_equipment_condition"
                                className="text-xs"
                            >
                                Target Condition
                            </Label>
                            <Select
                                value={conditionForm.data.condition}
                                onValueChange={(val) =>
                                    conditionForm.setData('condition', val)
                                }
                            >
                                <SelectTrigger
                                    id="new_equipment_condition"
                                    className="mt-1 text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {(
                                        conditionTarget?.allowed_transitions ??
                                        []
                                    ).map((cond) => (
                                        <SelectItem key={cond} value={cond}>
                                            {formatStatusLabel(cond)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={conditionForm.errors.condition}
                                className="mt-1"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="condition_reason"
                                className="text-xs"
                            >
                                Reason / Diagnostic Evidence{' '}
                                <span className="text-rose-500">*</span>
                            </Label>
                            <Textarea
                                id="condition_reason"
                                rows={3}
                                value={conditionForm.data.reason}
                                onChange={(e) =>
                                    conditionForm.setData(
                                        'reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="Explain why this inventory item condition is changing..."
                                className="mt-1 text-xs"
                            />
                            <InputError
                                message={conditionForm.errors.reason}
                                className="mt-1"
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConditionTarget(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={conditionForm.processing}
                                className="bg-ustp-navy text-white"
                            >
                                Save Condition Change
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
