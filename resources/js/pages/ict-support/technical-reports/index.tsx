import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    FileCheck2,
    FileText,
    Search,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { TechnicalReportForm } from '@/components/ict-support/TechnicalReportForm';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateShort, formatStatusLabel } from '@/lib/ict-support';
import type {
    EligibleRepairRequestOption,
    PaginatedResponse,
    TechnicalReportSummaryItem,
} from '@/types';

type Props = {
    reports: PaginatedResponse<TechnicalReportSummaryItem>;
    eligibleRequests: EligibleRepairRequestOption[];
    approvalStatuses: string[];
    repairOutcomes: string[];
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

export default function TechnicalReportsIndex({
    reports,
    eligibleRequests,
    approvalStatuses,
    repairOutcomes,
    filters,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [approvalStatus, setApprovalStatus] = useState(
        filters.approval_status,
    );
    const [activeDraftRequest, setActiveDraftRequest] =
        useState<EligibleRepairRequestOption | null>(null);

    function applyFilter(overrides?: Partial<typeof filters>) {
        const next = {
            search,
            approval_status: approvalStatus,
            ...overrides,
        };

        const params: Record<string, string> = {};

        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }

        if (next.approval_status !== 'all') {
            params.approval_status = next.approval_status;
        }

        router.get('/ict-support/technical-reports', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    const hasActiveFilters =
        filters.search !== '' || filters.approval_status !== 'all';

    return (
        <>
            <Head title="Technical Reports" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title="Technical Service Reports"
                        description="DPM Note 4.3 (Repairs Only) - Submit attributable repair reports and review immutable report revision history."
                        icon={FileCheck2}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="border-slate-200 bg-white text-xs"
                            >
                                <Link href="/ict-support/technical-services">
                                    Back to Technical Services
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {/* Repair-Eligible Requests Ready for Report Submission */}
                    {eligibleRequests.length > 0 && (
                        <section className="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 shadow-xs">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-sm font-semibold text-amber-950">
                                        Repair Requests Awaiting Technical Report ({eligibleRequests.length})
                                    </h2>
                                    <p className="text-xs text-amber-800">
                                        Completed or verified repair requests requiring a DPM Note 4.3 Technical Report before closure.
                                    </p>
                                </div>
                            </div>

                            <div className="grid gap-3 md:grid-cols-2">
                                {eligibleRequests.map((req) => (
                                    <div
                                        key={req.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-white p-3.5 text-xs"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2">
                                                <span className="font-semibold text-ustp-navy">
                                                    {req.form_number}
                                                </span>
                                                <WorkflowStatusBadge
                                                    status={req.status}
                                                />
                                            </div>
                                            <p className="mt-1 truncate text-slate-600">
                                                {req.requester_name} -{' '}
                                                {req.problem_description}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() =>
                                                setActiveDraftRequest(req)
                                            }
                                            className="h-8 bg-ustp-gold px-3 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                        >
                                            File Report
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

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
                                placeholder="Search report no., job request no., or diagnosis..."
                                className="border-slate-200 pl-9 text-xs"
                            />
                        </div>
                        <Select
                            value={approvalStatus}
                            onValueChange={(val) => {
                                setApprovalStatus(val);
                                applyFilter({ approval_status: val });
                            }}
                        >
                            <SelectTrigger className="w-full border-slate-200 text-xs sm:w-48">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All Approval Statuses
                                </SelectItem>
                                {approvalStatuses.map((s) => (
                                    <SelectItem key={s} value={s}>
                                        {formatStatusLabel(s)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {hasActiveFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setSearch('');
                                    setApprovalStatus('all');
                                    applyFilter({
                                        search: '',
                                        approval_status: 'all',
                                    });
                                }}
                                className="h-9 text-xs"
                            >
                                <X className="mr-1 size-3.5" />
                                Clear
                            </Button>
                        )}
                        <Button
                            type="submit"
                            size="sm"
                            className="h-9 bg-ustp-navy px-4 text-xs text-white"
                        >
                            Search
                        </Button>
                    </form>

                    {reports.data.length === 0 ? (
                        <div className="flex min-h-64 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <FileText className="mb-3 size-10 text-ustp-navy/40" />
                            <h2 className="text-sm font-semibold text-slate-800">
                                No technical reports found
                            </h2>
                            <p className="mt-1 max-w-md text-xs text-slate-500">
                                Technical reports are required for hardware repair requests under DPM Note 4.3.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-slate-200 bg-slate-50">
                                        <tr>
                                            {[
                                                'Report No.',
                                                'Job Request & Equipment',
                                                'Outcome',
                                                'Submitted By',
                                                'Approval Status',
                                                'Action',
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
                                        {reports.data.map((rep) => (
                                            <tr
                                                key={rep.id}
                                                className="hover:bg-slate-50/70"
                                            >
                                                <td className="px-4 py-3.5 align-top">
                                                    <Link
                                                        href={`/ict-support/technical-reports/${rep.id}`}
                                                        className="font-semibold text-ustp-navy hover:underline"
                                                    >
                                                        {rep.report_number}
                                                    </Link>
                                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                                        Rev. {rep.revision_no}
                                                    </p>
                                                </td>

                                                <td className="max-w-xs px-4 py-3.5 align-top text-xs">
                                                    {rep.job_request && (
                                                        <p className="font-semibold text-slate-800">
                                                            {
                                                                rep.job_request
                                                                    .form_number
                                                            }
                                                        </p>
                                                    )}
                                                    {rep.inventory_item && (
                                                        <p className="text-[11px] text-slate-500">
                                                            {
                                                                rep
                                                                    .inventory_item
                                                                    .item_name
                                                            }{' '}
                                                            (
                                                            {
                                                                rep
                                                                    .inventory_item
                                                                    .property_no
                                                            }
                                                            )
                                                        </p>
                                                    )}
                                                    <p className="mt-1 line-clamp-2 text-slate-600">
                                                        {rep.diagnostic_summary}
                                                    </p>
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <Badge
                                                        variant="outline"
                                                        className="border-slate-200 bg-slate-50 text-[11px]"
                                                    >
                                                        {formatStatusLabel(
                                                            rep.repair_outcome,
                                                        )}
                                                    </Badge>
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs text-slate-600">
                                                    <p>
                                                        {rep.submitted_by
                                                            ?.name ?? 'N/A'}
                                                    </p>
                                                    <p className="text-[11px] text-slate-400">
                                                        {formatDateShort(
                                                            rep.submitted_at,
                                                        )}
                                                    </p>
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <WorkflowStatusBadge
                                                        status={
                                                            rep.approval_status
                                                        }
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        size="sm"
                                                        className="h-8 border-slate-200 text-xs"
                                                    >
                                                        <Link
                                                            href={`/ict-support/technical-reports/${rep.id}`}
                                                        >
                                                            View
                                                            <ArrowUpRight className="ml-1 size-3.5" />
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="space-y-3 md:hidden">
                                {reports.data.map((rep) => (
                                    <div
                                        key={rep.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <Link
                                                href={`/ict-support/technical-reports/${rep.id}`}
                                                className="text-sm font-semibold text-ustp-navy hover:underline"
                                            >
                                                {rep.report_number}
                                            </Link>
                                            <WorkflowStatusBadge
                                                status={rep.approval_status}
                                            />
                                        </div>
                                        <p className="mt-1 line-clamp-2 text-xs text-slate-600">
                                            {rep.diagnostic_summary}
                                        </p>
                                        <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                            <Badge
                                                variant="outline"
                                                className="text-[10px]"
                                            >
                                                {formatStatusLabel(
                                                    rep.repair_outcome,
                                                )}
                                            </Badge>
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="h-8 text-xs"
                                            >
                                                <Link
                                                    href={`/ict-support/technical-reports/${rep.id}`}
                                                >
                                                    Open
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <PaginationBar
                                paginator={reports}
                                itemLabel="reports"
                            />
                        </>
                    )}
                </div>
            </div>

            <Dialog
                open={activeDraftRequest !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveDraftRequest(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            Submit Technical Report ({activeDraftRequest?.form_number})
                        </DialogTitle>
                        <DialogDescription>
                            Document repair diagnosis, work performed, parts used, and recommendation for ICT Director / Coordinator approval (DPM Note 4.3).
                        </DialogDescription>
                    </DialogHeader>
                    {activeDraftRequest && (
                        <TechnicalReportForm
                            key={activeDraftRequest.id}
                            jobRequestId={activeDraftRequest.id}
                            formNumber={activeDraftRequest.form_number}
                            items={activeDraftRequest.items}
                            repairOutcomes={repairOutcomes}
                            onCancel={() => setActiveDraftRequest(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
