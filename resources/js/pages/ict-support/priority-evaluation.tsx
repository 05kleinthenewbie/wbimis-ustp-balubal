import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    Download,
    Laptop,
    Paperclip,
    Search,
    SlidersHorizontal,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { useConfirm } from '@/components/confirm-provider';
import FormErrorSummary from '@/components/form-error-summary';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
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
import { formatDateTime, formatFileSize } from '@/lib/ict-support';
import type {
    EvaluationQueueItem,
    PaginatedResponse,
    SlaReferenceConfig,
} from '@/types';

type Props = {
    requests: PaginatedResponse<EvaluationQueueItem>;
    selectedRequestId: number | null;
    stats: {
        pending: number;
        evaluated: number;
        urgent: number;
        temp_replacement: number;
    };
    priorities: string[];
    slaReference: SlaReferenceConfig;
    filters: {
        search: string;
        status: string;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function PriorityEvaluationPage({
    requests,
    selectedRequestId,
    stats,
    priorities,
    slaReference,
    filters,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const confirm = useConfirm();

    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [activeId, setActiveId] = useState<number | null>(
        selectedRequestId ?? requests.data[0]?.id ?? null,
    );

    const activeItem =
        requests.data.find((item) => item.id === activeId) ??
        requests.data[0] ??
        null;

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        priority_level:
            activeItem?.priority_level ??
            activeItem?.suggested_priority ??
            'medium',
        priority_basis:
            activeItem?.priority_basis ?? activeItem?.suggested_basis ?? '',
        is_urgent: activeItem?.is_urgent ?? false,
        affects_entire_department:
            activeItem?.affects_entire_department ?? false,
        out_of_commission_since: activeItem?.out_of_commission_since ?? '',
        estimated_downtime_days: '',
    });

    function selectQueueItem(item: EvaluationQueueItem) {
        setActiveId(item.id);
        clearErrors();
        setData({
            priority_level: item.priority_level ?? item.suggested_priority,
            priority_basis: item.priority_basis ?? item.suggested_basis,
            is_urgent: item.is_urgent,
            affects_entire_department: item.affects_entire_department,
            out_of_commission_since: item.out_of_commission_since ?? '',
            estimated_downtime_days: '',
        });
    }

    function applyFilter(overrides?: Partial<typeof filters>) {
        const next = {
            search,
            status: statusFilter,
            ...overrides,
        };

        const params: Record<string, string> = {};

        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }

        if (next.status !== 'pending') {
            params.status = next.status;
        }

        router.get('/ict-support/priority-evaluation', params, {
            preserveState: false,
            preserveScroll: true,
        });
    }

    async function handleEvaluateSubmit(e: React.FormEvent) {
        e.preventDefault();

        if (!activeItem) {
            return;
        }

        const accepted = await confirm({
            title: 'Save priority evaluation?',
            description: `Record ${data.priority_level.toUpperCase()} priority for ${activeItem.form_number} under DPM-USTP-ICT-001 Note 2?`,
            confirmLabel: 'Save Evaluation',
        });

        if (!accepted) {
            return;
        }

        post(`/ict-support/priority-evaluation/${activeItem.id}`, {
            preserveState: false,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Priority saved for ${activeItem.form_number}.`);
            },
            onError: () => {
                toast.error('Please review the evaluation fields.');
            },
        });
    }

    return (
        <>
            <Head title="Request Priority Evaluation" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title="Request Priority Evaluation"
                        description="DPM Note 2 - Review backend priority analysis, affected assets, and FIFO queue order before dispatch."
                        icon={SlidersHorizontal}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="border-slate-200 bg-white text-xs text-slate-700"
                            >
                                <Link href="/ict-support/incoming">
                                    Back to Incoming Queue
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {/* Stats */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {[
                            {
                                label: 'Pending Evaluation',
                                value: stats.pending,
                            },
                            { label: 'Evaluated Queue', value: stats.evaluated },
                            { label: 'Urgent Requests', value: stats.urgent },
                            {
                                label: `Temp. Replacement (>${slaReference.replacement_threshold_days}d)`,
                                value: stats.temp_replacement,
                            },
                        ].map((card) => (
                            <div
                                key={card.label}
                                className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                            >
                                <p className="text-2xl font-semibold text-ustp-navy">
                                    {card.value}
                                </p>
                                <p className="text-[11px] text-slate-500">
                                    {card.label}
                                </p>
                            </div>
                        ))}
                    </div>

                    {/* Search & Status Filter */}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter();
                        }}
                        className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center"
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search form number, requestor, or description..."
                                className="border-slate-200 pl-9 text-xs"
                            />
                        </div>
                        <Select
                            value={statusFilter}
                            onValueChange={(val) => {
                                setStatusFilter(val);
                                applyFilter({ status: val });
                            }}
                        >
                            <SelectTrigger className="w-full border-slate-200 text-xs sm:w-52">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="pending">
                                    Pending Evaluation (Incoming)
                                </SelectItem>
                                <SelectItem value="evaluated">
                                    Evaluated
                                </SelectItem>
                                <SelectItem value="all">
                                    All Evaluatable Requests
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            type="submit"
                            size="sm"
                            className="h-9 bg-ustp-navy px-4 text-xs text-white"
                        >
                            Search
                        </Button>
                    </form>

                    {requests.data.length === 0 ? (
                        <div className="flex min-h-72 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <div className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                                <CheckCircle2 className="size-6" />
                            </div>
                            <h2 className="text-sm font-semibold text-slate-800">
                                No requests pending evaluation
                            </h2>
                            <p className="mt-1.5 max-w-md text-xs leading-5 text-slate-500">
                                Switch the status filter to view already evaluated requests or check the Incoming Requests queue.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-6 lg:grid-cols-12">
                            {/* Left Queue Ordered by Backend Priority + FIFO */}
                            <div className="space-y-3 lg:col-span-5">
                                <div className="space-y-2.5">
                                    {requests.data.map((item) => {
                                        const isSelected =
                                            activeItem?.id === item.id;

                                        return (
                                            <button
                                                key={item.id}
                                                type="button"
                                                onClick={() =>
                                                    selectQueueItem(item)
                                                }
                                                className={`w-full rounded-2xl border p-4 text-left shadow-sm transition-all ${
                                                    isSelected
                                                        ? 'border-ustp-navy bg-ustp-navy/5 ring-1 ring-ustp-navy'
                                                        : 'border-slate-200 bg-white hover:border-slate-300'
                                                }`}
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <span className="text-[10px] font-semibold tracking-wider text-slate-400 uppercase">
                                                            Queue #
                                                            {
                                                                item.queue_position
                                                            }
                                                        </span>
                                                        <p className="text-sm font-semibold text-ustp-navy">
                                                            {item.form_number}
                                                        </p>
                                                    </div>
                                                    <WorkflowStatusBadge
                                                        status={item.status}
                                                    />
                                                </div>

                                                <p className="mt-1.5 line-clamp-2 text-xs text-slate-700">
                                                    {item.problem_description}
                                                </p>

                                                <div className="mt-3 flex flex-wrap items-center gap-1.5">
                                                    <PriorityBadge
                                                        priority={
                                                            item.priority_level ??
                                                            item.suggested_priority
                                                        }
                                                    />
                                                    {item.affects_entire_department && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-amber-300 bg-amber-50 text-[10px] text-amber-800"
                                                        >
                                                            Dept-Wide
                                                        </Badge>
                                                    )}
                                                    {item.is_response_overdue && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-rose-300 bg-rose-50 text-[10px] text-rose-700"
                                                        >
                                                            SLA Overdue
                                                        </Badge>
                                                    )}
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>

                                <PaginationBar paginator={requests} />
                            </div>

                            {/* Right Evaluation Workspace */}
                            {activeItem && (
                                <div className="space-y-5 lg:col-span-7">
                                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h2 className="text-base font-semibold text-ustp-navy">
                                                        {activeItem.form_number}
                                                    </h2>
                                                    <WorkflowStatusBadge
                                                        status={
                                                            activeItem.status
                                                        }
                                                    />
                                                </div>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    {activeItem.requester?.name}{' '}
                                                    {activeItem.department?.name
                                                        ? `(${activeItem.department.name})`
                                                        : ''}{' '}
                                                    - Submitted{' '}
                                                    {formatDateTime(
                                                        activeItem.requested_at,
                                                    )}
                                                </p>
                                            </div>
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="h-8 border-slate-200 text-xs"
                                            >
                                                <Link
                                                    href={`/ict-support/requests/${activeItem.id}`}
                                                >
                                                    Full Details
                                                    <ArrowUpRight className="ml-1 size-3.5" />
                                                </Link>
                                            </Button>
                                        </div>

                                        {/* Backend Suggested Priority Read-Only Banner */}
                                        <div className="mt-4 rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 text-xs dark:border-indigo-500/30 dark:bg-indigo-950/30">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="font-semibold text-indigo-950 dark:text-indigo-200">
                                                    Backend Priority Analysis (DPM Note 2.1)
                                                </span>
                                                <PriorityBadge
                                                    priority={
                                                        activeItem.suggested_priority
                                                    }
                                                    prefix="Suggested"
                                                />
                                            </div>
                                            <p className="mt-1.5 leading-5 text-indigo-900 dark:text-indigo-300">
                                                {activeItem.suggested_basis}
                                            </p>
                                        </div>

                                        {/* Request Content */}
                                        <div className="mt-4 space-y-3 text-xs">
                                            <div>
                                                <p className="font-semibold text-slate-500 uppercase">
                                                    Problem Description
                                                </p>
                                                <p className="mt-1 rounded-xl border border-slate-100 bg-slate-50 p-3 leading-5 whitespace-pre-wrap text-slate-800">
                                                    {
                                                        activeItem.problem_description
                                                    }
                                                </p>
                                            </div>

                                            <div className="flex flex-wrap gap-1.5">
                                                {activeItem.services.map(
                                                    (svc) => (
                                                        <Badge
                                                            key={svc.id}
                                                            variant="outline"
                                                            className="border-slate-200 bg-slate-50 text-[11px]"
                                                        >
                                                            {svc.category_name}:{' '}
                                                            {
                                                                svc.service_type_name
                                                            }{' '}
                                                            (x{svc.quantity})
                                                        </Badge>
                                                    ),
                                                )}
                                            </div>

                                            {activeItem.items.length > 0 && (
                                                <div className="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                                                    <p className="mb-1.5 flex items-center gap-1.5 font-semibold text-slate-700">
                                                        <Laptop className="size-3.5 text-ustp-navy" />
                                                        Affected Inventory Equipment
                                                    </p>
                                                    <ul className="space-y-1">
                                                        {activeItem.items.map(
                                                            (row) => (
                                                                <li
                                                                    key={row.id}
                                                                >
                                                                    {
                                                                        row
                                                                            .inventory_item
                                                                            ?.item_name
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        row
                                                                            .inventory_item
                                                                            ?.property_no
                                                                    }
                                                                    )
                                                                    {row.reported_issue
                                                                        ? ` - ${row.reported_issue}`
                                                                        : ''}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </div>
                                            )}

                                            {activeItem.attachments.length >
                                                0 && (
                                                <div className="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                                                    <p className="mb-1.5 flex items-center gap-1.5 font-semibold text-slate-700">
                                                        <Paperclip className="size-3.5 text-ustp-navy" />
                                                        Attachments
                                                    </p>
                                                    <div className="flex flex-wrap gap-2">
                                                        {activeItem.attachments.map(
                                                            (att) => (
                                                                <a
                                                                    key={att.id}
                                                                    href={
                                                                        att.download_url
                                                                    }
                                                                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-medium text-ustp-navy hover:bg-slate-50"
                                                                >
                                                                    <Download className="size-3" />
                                                                    {
                                                                        att.original_name
                                                                    }{' '}
                                                                    (
                                                                    {formatFileSize(
                                                                        att.file_size,
                                                                    )}
                                                                    )
                                                                </a>
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            )}
                                        </div>

                                        {activeItem.qualifies_for_temp_replacement && (
                                            <div className="mt-4 flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                                <p>
                                                    Out-of-commission threshold (&gt;
                                                    {
                                                        slaReference.replacement_threshold_days
                                                    }{' '}
                                                    days) reached. Saving evaluation will flag temporary replacement eligibility under DPM Note 2.1.e.
                                                </p>
                                            </div>
                                        )}

                                        {/* Official Coordinator Evaluation Form */}
                                        <form
                                            onSubmit={handleEvaluateSubmit}
                                            className="mt-5 space-y-4 border-t border-slate-200 pt-5"
                                        >
                                            <h3 className="text-sm font-semibold text-ustp-navy">
                                                Official Coordinator Evaluation
                                            </h3>

                                            <FormErrorSummary
                                                errors={
                                                    errors as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                }
                                                labels={{
                                                    priority_level:
                                                        'Official Priority',
                                                    priority_basis:
                                                        'Evaluation Justification',
                                                }}
                                            />

                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <div>
                                                    <Label
                                                        htmlFor="priority_level"
                                                        className="text-xs font-medium text-slate-700"
                                                    >
                                                        Priority Classification
                                                    </Label>
                                                    <Select
                                                        value={
                                                            data.priority_level
                                                        }
                                                        onValueChange={(val) =>
                                                            setData(
                                                                'priority_level',
                                                                val,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            id="priority_level"
                                                            className="mt-1.5 border-slate-300 text-xs"
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {priorities.map(
                                                                (p) => (
                                                                    <SelectItem
                                                                        key={p}
                                                                        value={
                                                                            p
                                                                        }
                                                                    >
                                                                        {p
                                                                            .charAt(
                                                                                0,
                                                                            )
                                                                            .toUpperCase() +
                                                                            p.slice(
                                                                                1,
                                                                            )}{' '}
                                                                        (SLA{' '}
                                                                        {slaReference
                                                                            .resolution_hours[
                                                                            p
                                                                        ] ??
                                                                            72}
                                                                        h)
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        message={
                                                            errors.priority_level
                                                        }
                                                        className="mt-1"
                                                    />
                                                </div>

                                                <div>
                                                    <Label
                                                        htmlFor="estimated_downtime_days"
                                                        className="text-xs font-medium text-slate-700"
                                                    >
                                                        Estimated Downtime (Days)
                                                    </Label>
                                                    <Input
                                                        id="estimated_downtime_days"
                                                        type="number"
                                                        min={0}
                                                        max={365}
                                                        value={
                                                            data.estimated_downtime_days
                                                        }
                                                        onChange={(e) =>
                                                            setData(
                                                                'estimated_downtime_days',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder={`Flag >${slaReference.replacement_threshold_days} days if needed`}
                                                        className="mt-1.5 border-slate-300 text-xs"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.estimated_downtime_days
                                                        }
                                                        className="mt-1"
                                                    />
                                                </div>

                                                <div>
                                                    <Label
                                                        htmlFor="out_of_commission_since"
                                                        className="text-xs font-medium text-slate-700"
                                                    >
                                                        Out of Commission Since
                                                    </Label>
                                                    <Input
                                                        id="out_of_commission_since"
                                                        type="date"
                                                        value={
                                                            data.out_of_commission_since
                                                        }
                                                        onChange={(e) =>
                                                            setData(
                                                                'out_of_commission_since',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="mt-1.5 border-slate-300 text-xs"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.out_of_commission_since
                                                        }
                                                        className="mt-1"
                                                    />
                                                </div>
                                            </div>

                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <label
                                                    htmlFor="eval_dept_wide"
                                                    className="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs"
                                                >
                                                    <Checkbox
                                                        id="eval_dept_wide"
                                                        checked={
                                                            data.affects_entire_department
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            setData(
                                                                'affects_entire_department',
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                    />
                                                    <span className="font-medium text-slate-700">
                                                        Affects entire department
                                                    </span>
                                                </label>

                                                <label
                                                    htmlFor="eval_urgent"
                                                    className="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs"
                                                >
                                                    <Checkbox
                                                        id="eval_urgent"
                                                        checked={data.is_urgent}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            setData(
                                                                'is_urgent',
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                    />
                                                    <span className="font-medium text-slate-700">
                                                        Confirm as Urgent
                                                    </span>
                                                </label>
                                            </div>

                                            <div>
                                                <Label
                                                    htmlFor="priority_basis"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Evaluation Justification / Remarks{' '}
                                                    <span className="text-rose-500">
                                                        *
                                                    </span>
                                                </Label>
                                                <Textarea
                                                    id="priority_basis"
                                                    rows={3}
                                                    value={data.priority_basis}
                                                    onChange={(e) =>
                                                        setData(
                                                            'priority_basis',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Record evaluation justification per DPM-USTP-ICT-001..."
                                                    className="mt-1.5 border-slate-300 text-xs"
                                                />
                                                <InputError
                                                    message={
                                                        errors.priority_basis
                                                    }
                                                    className="mt-1"
                                                />
                                            </div>

                                            <div className="flex justify-end">
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        processing ||
                                                        !activeItem.can
                                                            .evaluatePriority
                                                    }
                                                    className="h-10 bg-ustp-gold px-5 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                                >
                                                    {processing && (
                                                        <Spinner className="mr-1.5 size-4" />
                                                    )}
                                                    Save Priority Evaluation
                                                </Button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
