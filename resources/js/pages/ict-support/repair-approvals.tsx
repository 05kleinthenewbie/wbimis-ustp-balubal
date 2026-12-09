import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    Download,
    History,
    Search,
    ShieldCheck,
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
import {
    formatDateTime,
    formatFileSize,
    formatStatusLabel,
} from '@/lib/ict-support';
import type { PaginatedResponse, RepairApprovalItem } from '@/types';

type Props = {
    reports: PaginatedResponse<RepairApprovalItem>;
    stats: {
        pending: number;
        revision_requested: number;
        approved: number;
        rejected: number;
    };
    approvalStatuses: string[];
    filters: {
        search: string;
        approval_status: string;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

const APPROVAL_BADGE_MAP: Record<string, string> = {
    pending: 'border-amber-300 bg-amber-50 text-amber-800',
    revision_requested: 'border-orange-300 bg-orange-50 text-orange-800',
    approved: 'border-emerald-300 bg-emerald-50 text-emerald-800',
    rejected: 'border-rose-300 bg-rose-50 text-rose-700',
};

export default function RepairApprovalsPage({
    reports,
    stats,
    approvalStatuses,
    filters,
}: Props) {
    const { flash } = usePage().props as FlashProps;
    const confirm = useConfirm();

    const [search, setSearch] = useState(filters.search);
    const [approvalStatus, setApprovalStatus] = useState(
        filters.approval_status || 'pending',
    );
    const [selectedReport, setSelectedReport] =
        useState<RepairApprovalItem | null>(null);

    const form = useForm({
        approval_status: 'approved',
        approver_remarks: '',
    });

    function applyFilters(nextSearch = search, nextStatus = approvalStatus) {
        router.get(
            '/ict-support/repair-approvals',
            {
                search: nextSearch || undefined,
                approval_status: nextStatus || 'pending',
            },
            { preserveState: true, replace: true },
        );
    }

    function openDecisionModal(report: RepairApprovalItem) {
        setSelectedReport(report);
        form.setData({
            approval_status: 'approved',
            approver_remarks: '',
        });
        form.clearErrors();
    }

    async function submitDecision(e: React.FormEvent) {
        e.preventDefault();

        if (!selectedReport) {
            return;
        }

        const isFinal =
            form.data.approval_status === 'approved' ||
            form.data.approval_status === 'rejected';

        if (isFinal) {
            const ok = await confirm({
                title: `Finalize ${formatStatusLabel(form.data.approval_status)} Decision?`,
                description: `Report ${selectedReport.report_number} will be locked as ${formatStatusLabel(form.data.approval_status)} and cannot be overwritten afterward.`,
                confirmLabel: 'Confirm Decision',
                destructive: form.data.approval_status === 'rejected',
            });

            if (!ok) {
                return;
            }
        }

        form.post(`/ict-support/repair-approvals/${selectedReport.id}/review`, {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedReport(null);
            },
        });
    }

    return (
        <>
            <Head title="Repair Approvals" />

            <div className="space-y-6 p-4 sm:p-6">
                <PageHeader
                    title="Repair Approvals Queue"
                    description="Review submitted Technical Reports for repair works (DPM-USTP-ICT-001 Note 4.3). Historical finalized decisions remain immutable."
                    icon={ShieldCheck}
                />

                {flash?.status && (
                    <StatusAlert message={flash.status} variant="success" />
                )}
                {flash?.error && (
                    <StatusAlert message={flash.error} variant="error" />
                )}

                {/* Queue Summary */}
                <div className="grid gap-3 sm:grid-cols-4">
                    <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                        <p className="text-xs font-medium text-amber-800">
                            Pending Review
                        </p>
                        <p className="mt-1 text-2xl font-bold text-[#1a1851]">
                            {stats.pending}
                        </p>
                    </div>
                    <div className="rounded-xl border border-orange-200 bg-orange-50/70 p-4">
                        <p className="text-xs font-medium text-orange-800">
                            Revision Requested
                        </p>
                        <p className="mt-1 text-2xl font-bold text-orange-700">
                            {stats.revision_requested}
                        </p>
                    </div>
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4">
                        <p className="text-xs font-medium text-emerald-800">
                            Approved Reports
                        </p>
                        <p className="mt-1 text-2xl font-bold text-emerald-700">
                            {stats.approved}
                        </p>
                    </div>
                    <div className="rounded-xl border border-rose-200 bg-rose-50/70 p-4">
                        <p className="text-xs font-medium text-rose-800">
                            Rejected Reports
                        </p>
                        <p className="mt-1 text-2xl font-bold text-rose-700">
                            {stats.rejected}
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
                                    applyFilters(search, approvalStatus);
                                }
                            }}
                            placeholder="Search report number, request number, diagnosis, or recommendation..."
                            className="pl-9"
                        />
                    </div>

                    <Select
                        value={approvalStatus}
                        onValueChange={(value) => {
                            setApprovalStatus(value);
                            applyFilters(search, value);
                        }}
                    >
                        <SelectTrigger className="w-52">
                            <SelectValue placeholder="Filter status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                All Approval Statuses
                            </SelectItem>
                            {approvalStatuses.map((status) => (
                                <SelectItem key={status} value={status}>
                                    {formatStatusLabel(status)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        onClick={() => applyFilters(search, approvalStatus)}
                        className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                    >
                        Apply
                    </Button>

                    {(search || approvalStatus !== 'pending') && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                setApprovalStatus('pending');
                                applyFilters('', 'pending');
                            }}
                        >
                            <X className="mr-1 size-4" />
                            Reset
                        </Button>
                    )}
                </div>

                {/* Reports List */}
                {reports.data.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                        <CheckCircle2 className="mx-auto size-8 text-slate-400" />
                        <p className="mt-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                            No technical repair reports match this filter.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-4">
                        {reports.data.map((report) => (
                            <div
                                key={report.id}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={`/ict-support/technical-reports/${report.id}`}
                                                className="text-base font-bold text-[#1a1851] hover:underline dark:text-[#fcb315]"
                                            >
                                                {report.report_number}
                                            </Link>
                                            <Badge variant="outline">
                                                Rev {report.revision_no}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className={
                                                    APPROVAL_BADGE_MAP[
                                                        report.approval_status
                                                    ] ?? ''
                                                }
                                            >
                                                {formatStatusLabel(
                                                    report.approval_status,
                                                )}
                                            </Badge>
                                            {report.job_request && (
                                                <WorkflowStatusBadge
                                                    status={
                                                        report.job_request
                                                            .status
                                                    }
                                                />
                                            )}
                                        </div>
                                        <p className="mt-1 text-xs text-slate-500">
                                            Submitted by{' '}
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {report.submitted_by?.name ??
                                                    'Unknown'}
                                            </span>{' '}
                                            on{' '}
                                            {formatDateTime(
                                                report.submitted_at,
                                            )}
                                            {report.job_request && (
                                                <>
                                                    {' '}
                                                    | Request{' '}
                                                    <Link
                                                        href={`/ict-support/requests/${report.job_request.id}`}
                                                        className="font-medium text-[#1a1851] hover:underline dark:text-[#fcb315]"
                                                    >
                                                        {
                                                            report.job_request
                                                                .form_number
                                                        }
                                                    </Link>
                                                    {report.job_request
                                                        .department_name &&
                                                        ` (${report.job_request.department_name})`}
                                                </>
                                            )}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={`/ict-support/technical-reports/${report.id}`}
                                            >
                                                Full Report
                                                <ArrowUpRight className="ml-1 size-3.5" />
                                            </Link>
                                        </Button>
                                        {report.can.approve && (
                                            <Button
                                                size="sm"
                                                className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                                                onClick={() =>
                                                    openDecisionModal(report)
                                                }
                                            >
                                                Review & Decide
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 grid gap-4 md:grid-cols-2">
                                    <div className="space-y-2 rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800/50">
                                        <p className="font-semibold text-slate-700 dark:text-slate-200">
                                            Diagnosis & Assessment
                                        </p>
                                        <p className="whitespace-pre-line text-slate-600 dark:text-slate-300">
                                            {report.diagnostic_summary}
                                        </p>
                                        {report.work_performed && (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Work Performed:{' '}
                                                </span>
                                                {report.work_performed}
                                            </p>
                                        )}
                                        {report.parts_used && (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Parts / Materials:{' '}
                                                </span>
                                                {report.parts_used}
                                            </p>
                                        )}
                                        <p className="text-slate-600 dark:text-slate-300">
                                            <span className="font-medium">
                                                Recommendation:{' '}
                                            </span>
                                            {report.recommendation}
                                        </p>
                                    </div>

                                    <div className="space-y-2 rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800/50">
                                        <p className="font-semibold text-slate-700 dark:text-slate-200">
                                            Equipment, Outcome & History
                                        </p>
                                        {report.inventory_item ? (
                                            <p className="text-slate-600 dark:text-slate-300">
                                                <span className="font-medium">
                                                    Equipment:{' '}
                                                </span>
                                                {
                                                    report.inventory_item
                                                        .item_name
                                                }{' '}
                                                (Prop:{' '}
                                                {
                                                    report.inventory_item
                                                        .property_no
                                                }
                                                ) -{' '}
                                                {formatStatusLabel(
                                                    report.inventory_item
                                                        .condition,
                                                )}
                                            </p>
                                        ) : (
                                            <p className="text-slate-500">
                                                No specific inventory item
                                                attached.
                                            </p>
                                        )}

                                        <p className="text-slate-600 dark:text-slate-300">
                                            <span className="font-medium">
                                                Repair Outcome:{' '}
                                            </span>
                                            {formatStatusLabel(
                                                report.repair_outcome,
                                            )}
                                        </p>

                                        {report.job_request &&
                                            report.job_request.defective_records
                                                .length > 0 && (
                                                <div className="flex items-start gap-1.5 text-amber-800 dark:text-amber-300">
                                                    <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                                                    <span>
                                                        Linked Defective Record:{' '}
                                                        {
                                                            report.job_request
                                                                .defective_records[0]
                                                                .damage_description
                                                        }
                                                    </span>
                                                </div>
                                            )}

                                        {report.previous_report && (
                                            <div className="flex items-center gap-1.5 text-slate-500">
                                                <History className="size-3.5" />
                                                Supersedes Rev{' '}
                                                {
                                                    report.previous_report
                                                        .revision_no
                                                }{' '}
                                                (
                                                {
                                                    report.previous_report
                                                        .report_number
                                                }
                                                )
                                            </div>
                                        )}

                                        {report.attachments.length > 0 && (
                                            <div className="flex flex-wrap gap-2 pt-1">
                                                {report.attachments.map(
                                                    (att) => (
                                                        <a
                                                            key={att.id}
                                                            href={
                                                                att.download_url
                                                            }
                                                            className="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-medium text-[#1a1851] hover:border-[#fcb315]"
                                                        >
                                                            <Download className="size-3" />
                                                            {att.original_name}{' '}
                                                            (
                                                            {formatFileSize(
                                                                att.file_size,
                                                            )}
                                                            )
                                                        </a>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {report.reviewed_at && (
                                    <div className="mt-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-800/30 dark:text-slate-300">
                                        <span className="font-semibold">
                                            Reviewed by{' '}
                                            {report.approver?.name ??
                                                'Approver'}
                                        </span>{' '}
                                        on {formatDateTime(report.reviewed_at)}
                                        {report.approver_remarks && (
                                            <p className="mt-1">
                                                Remarks:{' '}
                                                {report.approver_remarks}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                <PaginationBar paginator={reports} />
            </div>

            <Dialog
                open={selectedReport !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelectedReport(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            Review Repair Technical Report{' '}
                            {selectedReport?.report_number}
                        </DialogTitle>
                        <DialogDescription>
                            Approve, request a technician revision, or reject
                            this repair report. Finalized approvals and
                            rejections are preserved permanently.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitDecision} className="space-y-4">
                        <FormErrorSummary errors={form.errors} />

                        <div className="space-y-1.5">
                            <Label htmlFor="approval_status">Decision</Label>
                            <Select
                                value={form.data.approval_status}
                                onValueChange={(value) =>
                                    form.setData('approval_status', value)
                                }
                            >
                                <SelectTrigger id="approval_status">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="approved">
                                        Approve Repair Report
                                    </SelectItem>
                                    <SelectItem value="revision_requested">
                                        Request Technician Revision
                                    </SelectItem>
                                    <SelectItem value="rejected">
                                        Reject Repair Report
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="approver_remarks">
                                Approver Remarks{' '}
                                {form.data.approval_status !== 'approved'
                                    ? '(Required for Revision / Rejection)'
                                    : '(Optional)'}
                            </Label>
                            <Textarea
                                id="approver_remarks"
                                rows={3}
                                value={form.data.approver_remarks}
                                onChange={(e) =>
                                    form.setData(
                                        'approver_remarks',
                                        e.target.value,
                                    )
                                }
                                required={
                                    form.data.approval_status !== 'approved'
                                }
                                placeholder="Document approval rationale, required revisions, or repair authorization notes..."
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setSelectedReport(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                            >
                                {form.processing
                                    ? 'Submitting...'
                                    : 'Submit Decision'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
