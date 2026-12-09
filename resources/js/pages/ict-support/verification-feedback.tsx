import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Archive,
    ArrowUpRight,
    CheckCircle2,
    ClipboardCheck,
    RotateCcw,
    Search,
    Star,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { useConfirm } from '@/components/confirm-provider';
import FormErrorSummary from '@/components/form-error-summary';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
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
import { formatDateTime, formatStatusLabel } from '@/lib/ict-support';
import type { PaginatedResponse, VerificationFeedbackItem } from '@/types';

type Props = {
    requests: PaginatedResponse<VerificationFeedbackItem>;
    stats: {
        awaiting_verification: number;
        reopened: number;
        verified_ready: number;
        closed: number;
    };
    filters: {
        search: string;
        stage: string;
    };
    isAdmin: boolean;
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function VerificationFeedbackPage({
    requests,
    stats,
    filters,
    isAdmin,
}: Props) {
    const { flash } = usePage().props as FlashProps;
    const confirm = useConfirm();

    const [search, setSearch] = useState(filters.search);
    const [stage, setStage] = useState(filters.stage || 'pending');
    const [activeVerifyTarget, setActiveVerifyTarget] =
        useState<VerificationFeedbackItem | null>(null);
    const [activeCloseTarget, setActiveCloseTarget] =
        useState<VerificationFeedbackItem | null>(null);

    const verifyForm = useForm<{
        requester_verified: boolean;
        rating: number;
        feedback_comment: string;
        verification_remarks: string;
    }>({
        requester_verified: true,
        rating: 5,
        feedback_comment: '',
        verification_remarks: '',
    });

    const closeForm = useForm({
        remarks: '',
    });

    function applyFilters(nextSearch = search, nextStage = stage) {
        router.get(
            '/ict-support/verification-feedback',
            {
                search: nextSearch || undefined,
                stage: nextStage || 'pending',
            },
            { preserveState: true, replace: true },
        );
    }

    function openVerifyDialog(
        item: VerificationFeedbackItem,
        resolved: boolean,
    ) {
        setActiveVerifyTarget(item);
        verifyForm.setData({
            requester_verified: resolved,
            rating: 5,
            feedback_comment: '',
            verification_remarks: '',
        });
        verifyForm.clearErrors();
    }

    function submitVerification(e: React.FormEvent) {
        e.preventDefault();

        if (!activeVerifyTarget) {
            return;
        }

        verifyForm.post(
            `/ict-support/verification-feedback/${activeVerifyTarget.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveVerifyTarget(null);
                },
            },
        );
    }

    async function submitClose(e: React.FormEvent) {
        e.preventDefault();

        if (!activeCloseTarget) {
            return;
        }

        const ok = await confirm({
            title: `Close Request ${activeCloseTarget.form_number}?`,
            description:
                'This formally moves the request from verified/completed to Closed archive status. Ensure all repair approvals and requester feedback are complete.',
            confirmLabel: 'Close Request',
        });

        if (!ok) {
            return;
        }

        closeForm.post(
            `/ict-support/requests/${activeCloseTarget.id}/close`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveCloseTarget(null);
                    closeForm.reset();
                },
            },
        );
    }

    return (
        <>
            <Head title="Verification & Feedback" />

            <div className="space-y-6 p-4 sm:p-6">
                <PageHeader
                    title="Verification & Requestor Feedback"
                    description={
                        isAdmin
                            ? 'Monitor requester verification, reopenings, and formally close verified requests after repair approvals (FM-USTP-ICT-001).'
                            : 'Test completed technical work, confirm resolution with service feedback, or return unresolved issues for further action.'
                    }
                    icon={ClipboardCheck}
                />

                {flash?.status && (
                    <StatusAlert message={flash.status} variant="success" />
                )}
                {flash?.error && (
                    <StatusAlert message={flash.error} variant="error" />
                )}

                {/* Stage Summary */}
                <div className="grid gap-3 sm:grid-cols-4">
                    <div className="rounded-xl border border-purple-200 bg-purple-50/70 p-4">
                        <p className="text-xs font-medium text-purple-800">
                            Awaiting Verification
                        </p>
                        <p className="mt-1 text-2xl font-bold text-[#1a1851]">
                            {stats.awaiting_verification}
                        </p>
                    </div>
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4">
                        <p className="text-xs font-medium text-emerald-800">
                            Verified / Ready to Close
                        </p>
                        <p className="mt-1 text-2xl font-bold text-emerald-700">
                            {stats.verified_ready}
                        </p>
                    </div>
                    <div className="rounded-xl border border-rose-200 bg-rose-50/70 p-4">
                        <p className="text-xs font-medium text-rose-800">
                            Returned / Reopened
                        </p>
                        <p className="mt-1 text-2xl font-bold text-rose-700">
                            {stats.reopened}
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <p className="text-xs font-medium text-slate-600">
                            Formally Closed
                        </p>
                        <p className="mt-1 text-2xl font-bold text-slate-800">
                            {stats.closed}
                        </p>
                    </div>
                </div>

                {/* Filters */}
                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="relative min-w-60 flex-1">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    applyFilters(search, stage);
                                }
                            }}
                            placeholder="Search request number, description, or requestor..."
                            className="pl-9"
                        />
                    </div>

                    <Select
                        value={stage}
                        onValueChange={(value) => {
                            setStage(value);
                            applyFilters(search, value);
                        }}
                    >
                        <SelectTrigger className="w-56">
                            <SelectValue placeholder="Filter stage" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="pending">
                                Awaiting Verification
                            </SelectItem>
                            <SelectItem value="ready_to_close">
                                Verified / Ready to Close
                            </SelectItem>
                            <SelectItem value="reopened">
                                Returned / Reopened
                            </SelectItem>
                            <SelectItem value="verified_history">
                                Verification & Closure History
                            </SelectItem>
                            <SelectItem value="all">All Stages</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        onClick={() => applyFilters(search, stage)}
                        className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                    >
                        Apply
                    </Button>

                    {(search || stage !== 'pending') && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                setStage('pending');
                                applyFilters('', 'pending');
                            }}
                        >
                            <X className="mr-1 size-4" />
                            Reset
                        </Button>
                    )}
                </div>

                {/* Request List */}
                {requests.data.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                        <ClipboardCheck className="mx-auto size-8 text-slate-400" />
                        <p className="mt-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                            No requests currently in this verification stage.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-4">
                        {requests.data.map((item) => (
                            <div
                                key={item.id}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={`/ict-support/requests/${item.id}`}
                                                className="text-base font-bold text-[#1a1851] hover:underline dark:text-[#fcb315]"
                                            >
                                                {item.form_number}
                                            </Link>
                                            <WorkflowStatusBadge
                                                status={item.status}
                                            />
                                            {item.is_repair_request && (
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        item.has_approved_report
                                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                                            : 'border-amber-300 bg-amber-50 text-amber-800'
                                                    }
                                                >
                                                    {item.has_approved_report
                                                        ? 'Repair Report Approved'
                                                        : 'Repair Report Required'}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 text-xs text-slate-500">
                                            Requestor:{' '}
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {item.requester?.name ?? 'N/A'}
                                            </span>
                                            {item.department?.name &&
                                                ` (${item.department.name})`}
                                            {' | '}Assigned Staff:{' '}
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {item.assigned_staff?.name ??
                                                    'Unassigned'}
                                            </span>
                                            {item.completed_at &&
                                                ` | Completed: ${formatDateTime(item.completed_at)}`}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={`/ict-support/requests/${item.id}`}
                                            >
                                                Details
                                                <ArrowUpRight className="ml-1 size-3.5" />
                                            </Link>
                                        </Button>

                                        {item.can.verifyAndRate && (
                                            <>
                                                <Button
                                                    size="sm"
                                                    className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                                                    onClick={() =>
                                                        openVerifyDialog(
                                                            item,
                                                            true,
                                                        )
                                                    }
                                                >
                                                    <CheckCircle2 className="mr-1.5 size-4" />
                                                    Confirm Resolved & Rate
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="border-rose-300 text-rose-700 hover:bg-rose-50"
                                                    onClick={() =>
                                                        openVerifyDialog(
                                                            item,
                                                            false,
                                                        )
                                                    }
                                                >
                                                    <RotateCcw className="mr-1.5 size-4" />
                                                    Issue Persists
                                                </Button>
                                            </>
                                        )}

                                        {item.can.close && (
                                            <Button
                                                size="sm"
                                                className="bg-[#fcb315] font-semibold text-[#1a1851] hover:bg-[#fcb315]/90"
                                                onClick={() => {
                                                    setActiveCloseTarget(item);
                                                    closeForm.setData(
                                                        'remarks',
                                                        '',
                                                    );
                                                }}
                                            >
                                                <Archive className="mr-1.5 size-4" />
                                                Close Request
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 grid gap-4 md:grid-cols-2">
                                    <div className="space-y-2 rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800/50">
                                        <p className="font-semibold text-slate-700 dark:text-slate-200">
                                            Problem & Technical Summary
                                        </p>
                                        <p className="text-slate-600 dark:text-slate-300">
                                            {item.problem_description}
                                        </p>
                                        {item.staff_findings && (
                                            <p className="text-slate-700 dark:text-slate-200">
                                                <span className="font-medium">
                                                    Findings:{' '}
                                                </span>
                                                {item.staff_findings}
                                            </p>
                                        )}
                                        {item.recommendation && (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Recommendation:{' '}
                                                </span>
                                                {item.recommendation}
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-2 rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800/50">
                                        <p className="font-semibold text-slate-700 dark:text-slate-200">
                                            Verification & Feedback History
                                        </p>
                                        {item.rating !== null && (
                                            <div className="flex items-center gap-1 text-amber-600">
                                                {Array.from({ length: 5 }).map(
                                                    (_, idx) => (
                                                        <Star
                                                            key={idx}
                                                            className={`size-3.5 ${
                                                                idx <
                                                                (item.rating ??
                                                                    0)
                                                                    ? 'fill-[#fcb315] text-[#fcb315]'
                                                                    : 'text-slate-300'
                                                            }`}
                                                        />
                                                    ),
                                                )}
                                                <span className="ml-1 font-semibold text-slate-700 dark:text-slate-200">
                                                    {item.rating}/5
                                                </span>
                                            </div>
                                        )}
                                        {item.feedback_comment && (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Feedback:{' '}
                                                </span>
                                                {item.feedback_comment}
                                            </p>
                                        )}
                                        {item.verification_remarks && (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Remarks:{' '}
                                                </span>
                                                {item.verification_remarks}
                                            </p>
                                        )}
                                        {item.verification_history.length >
                                        0 ? (
                                            <ul className="space-y-1 border-t border-slate-200 pt-2 dark:border-slate-700">
                                                {item.verification_history.map(
                                                    (entry) => (
                                                        <li
                                                            key={entry.id}
                                                            className="text-[11px] text-slate-600 dark:text-slate-400"
                                                        >
                                                            <span className="font-medium">
                                                                {formatStatusLabel(
                                                                    entry.log_type,
                                                                )}
                                                            </span>{' '}
                                                            by{' '}
                                                            {entry.actor_name}{' '}
                                                            (
                                                            {formatDateTime(
                                                                entry.created_at,
                                                            )}
                                                            )
                                                            {entry.remarks
                                                                ? `: ${entry.remarks}`
                                                                : ''}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        ) : (
                                            <p className="text-slate-500">
                                                No verification records yet.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <PaginationBar paginator={requests} />
            </div>

            {/* Verify / Reopen Modal */}
            <Dialog
                open={activeVerifyTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveVerifyTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {verifyForm.data.requester_verified
                                ? `Verify Resolution: ${activeVerifyTarget?.form_number}`
                                : `Report Unresolved Issue: ${activeVerifyTarget?.form_number}`}
                        </DialogTitle>
                        <DialogDescription>
                            {verifyForm.data.requester_verified
                                ? 'Confirm that the technical service resolved your issue and rate the service quality.'
                                : 'Returning this request sends it back to the assigned ICT technician with status Reopened.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitVerification} className="space-y-4">
                        <FormErrorSummary errors={verifyForm.errors} />

                        {verifyForm.data.requester_verified ? (
                            <>
                                <div className="space-y-1.5">
                                    <Label>Service Rating (1 to 5)</Label>
                                    <div className="flex items-center gap-2">
                                        {[1, 2, 3, 4, 5].map((score) => (
                                            <button
                                                key={score}
                                                type="button"
                                                onClick={() =>
                                                    verifyForm.setData(
                                                        'rating',
                                                        score,
                                                    )
                                                }
                                                className={`flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-semibold transition ${
                                                    verifyForm.data.rating >=
                                                    score
                                                        ? 'border-[#fcb315] bg-[#fcb315]/20 text-[#1a1851]'
                                                        : 'border-slate-200 text-slate-500'
                                                }`}
                                            >
                                                <Star
                                                    className={`size-3.5 ${
                                                        verifyForm.data
                                                            .rating >= score
                                                            ? 'fill-[#fcb315] text-[#fcb315]'
                                                            : ''
                                                    }`}
                                                />
                                                {score}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="feedback_comment">
                                        Feedback Comment (Optional)
                                    </Label>
                                    <Textarea
                                        id="feedback_comment"
                                        rows={3}
                                        value={verifyForm.data.feedback_comment}
                                        onChange={(e) =>
                                            verifyForm.setData(
                                                'feedback_comment',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Share comments about the service speed, communication, or outcome..."
                                    />
                                </div>
                            </>
                        ) : (
                            <div className="space-y-1.5">
                                <Label htmlFor="verification_remarks">
                                    Unresolved Issue Details (Required)
                                </Label>
                                <Textarea
                                    id="verification_remarks"
                                    rows={3}
                                    required
                                    value={verifyForm.data.verification_remarks}
                                    onChange={(e) =>
                                        verifyForm.setData(
                                            'verification_remarks',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Explain what issue remains or what still fails testing..."
                                />
                            </div>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setActiveVerifyTarget(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={verifyForm.processing}
                                className={
                                    verifyForm.data.requester_verified
                                        ? 'bg-[#1a1851] text-white hover:bg-[#1a1851]/90'
                                        : 'bg-rose-600 text-white hover:bg-rose-700'
                                }
                            >
                                {verifyForm.processing
                                    ? 'Submitting...'
                                    : verifyForm.data.requester_verified
                                      ? 'Confirm & Submit Feedback'
                                      : 'Reopen Request'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Close Request Modal */}
            <Dialog
                open={activeCloseTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveCloseTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Formally Close {activeCloseTarget?.form_number}
                        </DialogTitle>
                        <DialogDescription>
                            Add optional coordinator closure remarks before
                            archiving this request as Closed.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitClose} className="space-y-4">
                        <FormErrorSummary errors={closeForm.errors} />

                        <div className="space-y-1.5">
                            <Label htmlFor="close_remarks">
                                Closure Remarks (Optional)
                            </Label>
                            <Textarea
                                id="close_remarks"
                                rows={3}
                                value={closeForm.data.remarks}
                                onChange={(e) =>
                                    closeForm.setData('remarks', e.target.value)
                                }
                                placeholder="DPM closure confirmation notes..."
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setActiveCloseTarget(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={closeForm.processing}
                                className="bg-[#fcb315] font-semibold text-[#1a1851] hover:bg-[#fcb315]/90"
                            >
                                {closeForm.processing
                                    ? 'Closing...'
                                    : 'Close Request'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
