import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    Inbox,
    MessageSquareWarning,
    Search,
    SlidersHorizontal,
    X,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { useConfirm } from '@/components/confirm-provider';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import { formatChannelLabel, formatDateShort } from '@/lib/ict-support';
import type {
    IctServiceCategoryOption,
    IncomingJobRequestItem,
    PaginatedResponse,
    SlaReferenceConfig,
} from '@/types';

type Props = {
    requests: PaginatedResponse<IncomingJobRequestItem>;
    stats: {
        total: number;
        incoming: number;
        needs_info: number;
        urgent: number;
        overdue: number;
    };
    categories: Pick<IctServiceCategoryOption, 'id' | 'name'>[];
    priorities: string[];
    slaReference: SlaReferenceConfig;
    filters: {
        search: string;
        status: string;
        priority: string;
        category_id: string;
        overdue: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function IncomingRequests({
    requests,
    stats,
    categories,
    priorities,
    slaReference,
    filters,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const confirm = useConfirm();

    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [categoryId, setCategoryId] = useState(filters.category_id);
    const [overdueOnly, setOverdueOnly] = useState(filters.overdue);

    const [acknowledgingId, setAcknowledgingId] = useState<number | null>(null);
    const [infoTarget, setInfoTarget] =
        useState<IncomingJobRequestItem | null>(null);
    const [rejectTarget, setRejectTarget] =
        useState<IncomingJobRequestItem | null>(null);

    const infoForm = useForm({ info_requested_note: '' });
    const rejectForm = useForm({ rejection_reason: '' });

    function applyFilters(overrides?: Partial<typeof filters>) {
        const next = {
            search,
            status,
            priority,
            category_id: categoryId,
            overdue: overdueOnly,
            ...overrides,
        };

        const params: Record<string, string> = {};

        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }

        if (next.status !== 'incoming_all') {
            params.status = next.status;
        }

        if (next.priority !== 'all') {
            params.priority = next.priority;
        }

        if (next.category_id !== 'all') {
            params.category_id = next.category_id;
        }

        if (next.overdue) {
            params.overdue = '1';
        }

        router.get('/ict-support/incoming', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function clearFilters() {
        setSearch('');
        setStatus('incoming_all');
        setPriority('all');
        setCategoryId('all');
        setOverdueOnly(false);
        applyFilters({
            search: '',
            status: 'incoming_all',
            priority: 'all',
            category_id: 'all',
            overdue: false,
        });
    }

    async function handleAcknowledge(item: IncomingJobRequestItem) {
        const accepted = await confirm({
            title: 'Acknowledge incoming request',
            description: `Record initial ICT Help Desk acknowledgement for ${item.form_number} (${item.requester?.name ?? 'Requestor'})?`,
            confirmLabel: 'Acknowledge',
        });

        if (!accepted) {
            return;
        }

        router.post(
            `/ict-support/incoming/${item.id}/acknowledge`,
            {},
            {
                preserveScroll: true,
                onStart: () => setAcknowledgingId(item.id),
                onFinish: () => setAcknowledgingId(null),
                onSuccess: () => {
                    toast.success(`Acknowledged ${item.form_number}.`);
                },
            },
        );
    }

    function submitRequestInfo(e: React.FormEvent) {
        e.preventDefault();

        if (!infoTarget) {
            return;
        }

        infoForm.post(`/ict-support/incoming/${infoTarget.id}/request-info`, {
            preserveScroll: true,
            onSuccess: () => {
                setInfoTarget(null);
                infoForm.reset();
                toast.success('Request returned to requester for details.');
            },
        });
    }

    function submitReject(e: React.FormEvent) {
        e.preventDefault();

        if (!rejectTarget) {
            return;
        }

        rejectForm.post(`/ict-support/incoming/${rejectTarget.id}/reject`, {
            preserveScroll: true,
            onSuccess: () => {
                setRejectTarget(null);
                rejectForm.reset();
                toast.success('Job request rejected.');
            },
        });
    }

    const hasActiveFilters =
        filters.search !== '' ||
        filters.status !== 'incoming_all' ||
        filters.priority !== 'all' ||
        filters.category_id !== 'all' ||
        filters.overdue;

    return (
        <>
            <Head title="Incoming Job Requests" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title="Incoming Requests Queue"
                        description={`DPM Note 1 Intake - ${slaReference.response_hours}-working-hour initial response SLA, ordered by urgency and FIFO.`}
                        icon={Inbox}
                        actions={
                            <Button
                                asChild
                                className="h-10 bg-ustp-navy px-4 text-xs font-semibold text-white hover:bg-ustp-navy-light"
                            >
                                <Link href="/ict-support/priority-evaluation">
                                    <SlidersHorizontal className="mr-1.5 size-4 text-ustp-gold" />
                                    Priority Evaluation Queue
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {/* Stats */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                        {[
                            { label: 'Total Intake Queue', value: stats.total },
                            {
                                label: 'Pending Evaluation',
                                value: stats.incoming,
                            },
                            {
                                label: 'Awaiting User Info',
                                value: stats.needs_info,
                            },
                            { label: 'Urgent Requests', value: stats.urgent },
                            {
                                label: 'Response SLA Overdue',
                                value: stats.overdue,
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

                    {/* Filters */}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                    >
                        <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-5">
                            <div className="relative lg:col-span-2">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search request no., requestor, or issue..."
                                    aria-label="Search incoming requests"
                                    className="border-slate-200 pl-9 text-xs"
                                />
                            </div>

                            <Select
                                value={status}
                                onValueChange={(val) => {
                                    setStatus(val);
                                    applyFilters({ status: val });
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter intake status"
                                    className="border-slate-200 text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="incoming_all">
                                        All Intake (Incoming + Needs Info)
                                    </SelectItem>
                                    <SelectItem value="incoming">
                                        Pending Evaluation (Incoming)
                                    </SelectItem>
                                    <SelectItem value="needs_info">
                                        Needs Info
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <Select
                                value={priority}
                                onValueChange={(val) => {
                                    setPriority(val);
                                    applyFilters({ priority: val });
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter suggested priority"
                                    className="border-slate-200 text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Priorities
                                    </SelectItem>
                                    {priorities.map((p) => (
                                        <SelectItem key={p} value={p}>
                                            {p.charAt(0).toUpperCase() +
                                                p.slice(1)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={categoryId}
                                onValueChange={(val) => {
                                    setCategoryId(val);
                                    applyFilters({ category_id: val });
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter category"
                                    className="border-slate-200 text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Categories
                                    </SelectItem>
                                    {categories.map((c) => (
                                        <SelectItem
                                            key={c.id}
                                            value={String(c.id)}
                                        >
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-slate-600">
                                <input
                                    type="checkbox"
                                    checked={overdueOnly}
                                    onChange={(e) => {
                                        const checked = e.target.checked;
                                        setOverdueOnly(checked);
                                        applyFilters({ overdue: checked });
                                    }}
                                    className="rounded border-slate-300"
                                />
                                Show overdue response SLA only
                            </label>

                            <div className="flex items-center gap-2">
                                {hasActiveFilters && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={clearFilters}
                                        className="h-8 text-xs text-slate-600"
                                    >
                                        <X className="mr-1 size-3.5" />
                                        Clear
                                    </Button>
                                )}
                                <Button
                                    type="submit"
                                    size="sm"
                                    className="h-8 bg-ustp-navy text-xs text-white hover:bg-ustp-navy-light"
                                >
                                    Apply Filters
                                </Button>
                            </div>
                        </div>
                    </form>

                    {/* List / Empty State */}
                    {requests.data.length === 0 ? (
                        <div className="flex min-h-72 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <div className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                                <CheckCircle2 className="size-6" />
                            </div>
                            <h2 className="text-sm font-semibold text-slate-800">
                                Incoming queue is clear
                            </h2>
                            <p className="mt-1.5 max-w-md text-xs leading-5 text-slate-500">
                                {hasActiveFilters
                                    ? 'No incoming requests match the selected filters.'
                                    : 'All submitted job requests have already been evaluated or processed.'}
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:block">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-slate-200 bg-slate-50">
                                        <tr>
                                            {[
                                                'Request No.',
                                                'Requestor & Dept',
                                                'Category & Issue',
                                                'Date',
                                                'Suggested Priority',
                                                'Status',
                                                'Actions',
                                            ].map((h) => (
                                                <th
                                                    key={h}
                                                    className="px-4 py-3 text-left text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {h}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {requests.data.map((item) => (
                                            <tr
                                                key={item.id}
                                                className={`transition-colors hover:bg-slate-50/70 ${
                                                    item.is_urgent ||
                                                    item.suggested_priority ===
                                                        'urgent'
                                                        ? 'bg-rose-50/25'
                                                        : ''
                                                }`}
                                            >
                                                <td className="px-4 py-3.5 align-top">
                                                    <Link
                                                        href={`/ict-support/requests/${item.id}`}
                                                        className="font-semibold text-ustp-navy hover:underline"
                                                    >
                                                        {item.form_number}
                                                    </Link>
                                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                                        {formatChannelLabel(
                                                            item.request_channel,
                                                        )}
                                                    </p>
                                                    {item.is_response_overdue && (
                                                        <span className="mt-1 inline-flex items-center gap-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                                            <AlertTriangle className="size-3" />
                                                            SLA Overdue
                                                        </span>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs">
                                                    <p className="font-semibold text-slate-800">
                                                        {item.requester?.name ??
                                                            'N/A'}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500">
                                                        {item.department
                                                            ?.name ??
                                                            item.campus?.name ??
                                                            'N/A'}
                                                    </p>
                                                </td>

                                                <td className="max-w-xs px-4 py-3.5 align-top">
                                                    <div className="flex flex-wrap gap-1">
                                                        {item.services.map(
                                                            (svc) => (
                                                                <Badge
                                                                    key={svc.id}
                                                                    variant="outline"
                                                                    className="border-slate-200 bg-slate-50 text-[10px]"
                                                                >
                                                                    {svc.category_name ??
                                                                        svc.service_type_name}
                                                                </Badge>
                                                            ),
                                                        )}
                                                        {item.affects_entire_department && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-amber-300 bg-amber-50 text-[10px] text-amber-800"
                                                            >
                                                                Dept-Wide
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="mt-1 line-clamp-2 text-xs text-slate-700">
                                                        {
                                                            item.problem_description
                                                        }
                                                    </p>
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs text-slate-600">
                                                    {formatDateShort(
                                                        item.requested_at,
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <PriorityBadge
                                                        priority={
                                                            item.priority_level ??
                                                            item.suggested_priority
                                                        }
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <WorkflowStatusBadge
                                                        status={item.status}
                                                    />
                                                    {item.status ===
                                                        'incoming' && (
                                                        <p className="mt-1 text-[10px] font-medium text-amber-700">
                                                            Pending evaluation
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {item.can.acknowledge &&
                                                            !item.responded_at && (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        acknowledgingId ===
                                                                        item.id
                                                                    }
                                                                    onClick={() =>
                                                                        handleAcknowledge(
                                                                            item,
                                                                        )
                                                                    }
                                                                    className="h-7 border-slate-200 px-2 text-[11px]"
                                                                >
                                                                    Acknowledge
                                                                </Button>
                                                            )}

                                                        {item.can
                                                            .evaluatePriority && (
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                className="h-7 bg-ustp-gold px-2.5 text-[11px] font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                                            >
                                                                <Link
                                                                    href={`/ict-support/priority-evaluation?request=${item.id}`}
                                                                >
                                                                    Evaluate
                                                                </Link>
                                                            </Button>
                                                        )}

                                                        {item.can
                                                            .requestInfo && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    infoForm.reset();
                                                                    setInfoTarget(
                                                                        item,
                                                                    );
                                                                }}
                                                                className="h-7 border-orange-200 px-2 text-[11px] text-orange-700 hover:bg-orange-50"
                                                            >
                                                                <MessageSquareWarning className="mr-1 size-3" />
                                                                Need Info
                                                            </Button>
                                                        )}

                                                        {item.can.reject && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    rejectForm.reset();
                                                                    setRejectTarget(
                                                                        item,
                                                                    );
                                                                }}
                                                                className="h-7 border-rose-200 px-2 text-[11px] text-rose-700 hover:bg-rose-50"
                                                            >
                                                                <XCircle className="mr-1 size-3" />
                                                                Reject
                                                            </Button>
                                                        )}

                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 px-2 text-[11px] text-ustp-navy"
                                                        >
                                                            <Link
                                                                href={`/ict-support/requests/${item.id}`}
                                                            >
                                                                Details
                                                                <ArrowUpRight className="ml-0.5 size-3" />
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {/* Tablet / Mobile Cards */}
                            <div className="space-y-3 lg:hidden">
                                {requests.data.map((item) => (
                                    <div
                                        key={item.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <Link
                                                    href={`/ict-support/requests/${item.id}`}
                                                    className="text-sm font-semibold text-ustp-navy hover:underline"
                                                >
                                                    {item.form_number}
                                                </Link>
                                                <p className="text-xs text-slate-600">
                                                    {item.requester?.name} -{' '}
                                                    {formatDateShort(
                                                        item.requested_at,
                                                    )}
                                                </p>
                                            </div>
                                            <WorkflowStatusBadge
                                                status={item.status}
                                            />
                                        </div>

                                        <p className="mt-2 line-clamp-2 text-xs text-slate-700">
                                            {item.problem_description}
                                        </p>

                                        <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                                            <PriorityBadge
                                                priority={
                                                    item.priority_level ??
                                                    item.suggested_priority
                                                }
                                            />
                                            {item.can.evaluatePriority && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    className="ml-auto h-8 bg-ustp-gold text-xs font-semibold text-ustp-navy"
                                                >
                                                    <Link
                                                        href={`/ict-support/priority-evaluation?request=${item.id}`}
                                                    >
                                                        Evaluate
                                                    </Link>
                                                </Button>
                                            )}
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="h-8 border-slate-200 text-xs"
                                            >
                                                <Link
                                                    href={`/ict-support/requests/${item.id}`}
                                                >
                                                    Details
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <PaginationBar paginator={requests} />
                        </>
                    )}
                </div>
            </div>

            {/* Request More Info Dialog */}
            <Dialog
                open={infoTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setInfoTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Request Additional Details</DialogTitle>
                        <DialogDescription>
                            Specify what missing details are needed for{' '}
                            {infoTarget?.form_number}. The requester will be notified to resubmit.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitRequestInfo} className="space-y-3">
                        <div>
                            <Label
                                htmlFor="info_requested_note"
                                className="text-xs"
                            >
                                Details Needed
                            </Label>
                            <Textarea
                                id="info_requested_note"
                                rows={3}
                                value={infoForm.data.info_requested_note}
                                onChange={(e) =>
                                    infoForm.setData(
                                        'info_requested_note',
                                        e.target.value,
                                    )
                                }
                                placeholder="e.g. Please provide property number or exact room location."
                                className="mt-1 text-xs"
                            />
                            <InputError
                                message={infoForm.errors.info_requested_note}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setInfoTarget(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={infoForm.processing}
                                className="bg-ustp-navy text-white"
                            >
                                Send Info Request
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Reject Request Dialog */}
            <Dialog
                open={rejectTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRejectTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-rose-700">
                            Reject Job Request
                        </DialogTitle>
                        <DialogDescription>
                            Provide an official rejection reason for{' '}
                            {rejectTarget?.form_number}. This closes the request.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReject} className="space-y-3">
                        <div>
                            <Label
                                htmlFor="rejection_reason"
                                className="text-xs"
                            >
                                Rejection Reason
                            </Label>
                            <Textarea
                                id="rejection_reason"
                                rows={3}
                                value={rejectForm.data.rejection_reason}
                                onChange={(e) =>
                                    rejectForm.setData(
                                        'rejection_reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="Explain why this request cannot be processed..."
                                className="mt-1 text-xs"
                            />
                            <InputError
                                message={rejectForm.errors.rejection_reason}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setRejectTarget(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={rejectForm.processing}
                            >
                                Confirm Rejection
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
