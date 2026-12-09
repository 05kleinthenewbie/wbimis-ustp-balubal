import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    Download,
    FileCheck2,
    History,
    Laptop,
    Paperclip,
} from 'lucide-react';
import { useState } from 'react';
import { BackButton } from '@/components/back-button';
import { TechnicalReportForm } from '@/components/ict-support/TechnicalReportForm';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    formatDateTime,
    formatFileSize,
    formatStatusLabel,
} from '@/lib/ict-support';
import type { TechnicalReportDetail } from '@/types';

type Props = {
    report: TechnicalReportDetail;
    jobRequest: {
        id: number;
        form_number: string;
        status: string;
        problem_description: string;
        requester_name: string;
        department_name: string | null;
        items: {
            inventory_item_id: number;
            property_no: string | null;
            item_name: string | null;
            condition: string | null;
        }[];
    };
    repairOutcomes: string[];
    can: {
        createRevision: boolean;
        update: boolean;
        approve: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function TechnicalReportShow({
    report,
    jobRequest,
    repairOutcomes,
    can,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const [showRevisionForm, setShowRevisionForm] = useState(false);

    return (
        <>
            <Head title={report.report_number} />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-6xl space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <BackButton href="/ict-support/technical-reports" />
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant="outline"
                                className="border-ustp-navy/20 bg-white text-xs font-semibold text-ustp-navy"
                            >
                                Revision {report.revision_no}
                            </Badge>
                            <WorkflowStatusBadge
                                status={report.approval_status}
                            />
                        </div>
                    </div>

                    <PageHeader
                        title={report.report_number}
                        description={`Job Request: ${jobRequest.form_number} | Submitted by ${report.submitted_by?.name ?? 'N/A'} on ${formatDateTime(report.submitted_at)}`}
                        icon={FileCheck2}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="border-slate-200 bg-white text-xs"
                            >
                                <Link
                                    href={`/ict-support/technical-services/${jobRequest.id}`}
                                >
                                    Service Workspace
                                    <ArrowUpRight className="ml-1 size-3.5" />
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {report.approval_status === 'revision_requested' && (
                        <div className="rounded-2xl border border-orange-200 bg-orange-50 p-5 text-xs text-orange-900">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="flex items-start gap-2.5">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0 text-orange-600" />
                                    <div>
                                        <p className="font-semibold">
                                            Revision Requested by{' '}
                                            {report.approver?.name ??
                                                'Approver'}
                                        </p>
                                        <p className="mt-1 leading-5">
                                            {report.approver_remarks}
                                        </p>
                                    </div>
                                </div>
                                {can.createRevision && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() =>
                                            setShowRevisionForm((v) => !v)
                                        }
                                        className="h-8 bg-ustp-gold text-xs font-semibold text-ustp-navy"
                                    >
                                        {showRevisionForm
                                            ? 'Hide Revision Form'
                                            : 'Submit Revision'}
                                    </Button>
                                )}
                            </div>

                            {showRevisionForm && can.createRevision && (
                                <div className="mt-4 rounded-xl border border-orange-200 bg-white p-4">
                                    <TechnicalReportForm
                                        jobRequestId={jobRequest.id}
                                        formNumber={jobRequest.form_number}
                                        items={jobRequest.items}
                                        repairOutcomes={repairOutcomes}
                                        previousReportId={report.id}
                                        defaultValues={{
                                            inventory_item_id:
                                                report.inventory_item?.id,
                                            service_dates: report.service_dates,
                                            diagnostic_summary:
                                                report.diagnostic_summary,
                                            work_performed:
                                                report.work_performed,
                                            parts_used: report.parts_used,
                                            equipment_condition:
                                                report.equipment_condition,
                                            recommendation:
                                                report.recommendation,
                                            repair_outcome:
                                                report.repair_outcome,
                                        }}
                                        onCancel={() =>
                                            setShowRevisionForm(false)
                                        }
                                    />
                                </div>
                            )}
                        </div>
                    )}

                    <div className="grid gap-6 lg:grid-cols-3">
                        <div className="space-y-6 lg:col-span-2">
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <h2 className="border-b border-slate-100 pb-3 text-sm font-semibold text-ustp-navy">
                                    Technical Service Report Details
                                </h2>

                                <dl className="mt-4 space-y-4 text-xs">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <dt className="font-semibold text-slate-400 uppercase">
                                                Service Dates
                                            </dt>
                                            <dd className="mt-1 text-slate-800">
                                                {report.service_dates ??
                                                    'Not specified'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-semibold text-slate-400 uppercase">
                                                Service Result / Outcome
                                            </dt>
                                            <dd className="mt-1 font-semibold text-ustp-navy">
                                                {formatStatusLabel(
                                                    report.repair_outcome,
                                                )}
                                            </dd>
                                        </div>
                                    </div>

                                    <div>
                                        <dt className="font-semibold text-slate-400 uppercase">
                                            Problem Diagnosis Summary
                                        </dt>
                                        <dd className="mt-1 rounded-xl border border-slate-100 bg-slate-50 p-3 leading-5 whitespace-pre-wrap text-slate-800">
                                            {report.diagnostic_summary}
                                        </dd>
                                    </div>

                                    {report.work_performed && (
                                        <div>
                                            <dt className="font-semibold text-slate-400 uppercase">
                                                Work Performed
                                            </dt>
                                            <dd className="mt-1 rounded-xl border border-slate-100 bg-slate-50 p-3 leading-5 whitespace-pre-wrap text-slate-800">
                                                {report.work_performed}
                                            </dd>
                                        </div>
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <dt className="font-semibold text-slate-400 uppercase">
                                                Parts / Materials Used
                                            </dt>
                                            <dd className="mt-1 text-slate-700">
                                                {report.parts_used ??
                                                    'None recorded'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-semibold text-slate-400 uppercase">
                                                Reported Equipment Condition
                                            </dt>
                                            <dd className="mt-1 capitalize text-slate-700">
                                                {report.equipment_condition
                                                    ? formatStatusLabel(
                                                          report.equipment_condition,
                                                      )
                                                    : 'Not specified'}
                                            </dd>
                                        </div>
                                    </div>

                                    <div>
                                        <dt className="font-semibold text-slate-400 uppercase">
                                            Recommendation
                                        </dt>
                                        <dd className="mt-1 rounded-xl border border-slate-100 bg-slate-50 p-3 leading-5 whitespace-pre-wrap text-slate-800">
                                            {report.recommendation}
                                        </dd>
                                    </div>
                                </dl>
                            </section>

                            {report.attachments.length > 0 && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                    <div className="mb-3 flex items-center gap-2">
                                        <Paperclip className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Report Attachments
                                        </h2>
                                    </div>
                                    <ul className="space-y-2 text-xs">
                                        {report.attachments.map((att) => (
                                            <li
                                                key={att.id}
                                                className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2"
                                            >
                                                <span>
                                                    {att.original_name} (
                                                    {formatFileSize(
                                                        att.file_size,
                                                    )}
                                                    )
                                                </span>
                                                <a
                                                    href={att.download_url}
                                                    className="inline-flex items-center gap-1 font-medium text-ustp-navy hover:underline"
                                                >
                                                    <Download className="size-3.5" />
                                                    Download
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}

                            {/* Revision & Audit History */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="mb-3 flex items-center gap-2">
                                    <History className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Report History & Revisions
                                    </h2>
                                </div>

                                <div className="space-y-3 text-xs">
                                    {report.previous_report && (
                                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                            Supersedes:{' '}
                                            <Link
                                                href={`/ict-support/technical-reports/${report.previous_report.id}`}
                                                className="font-semibold text-ustp-navy hover:underline"
                                            >
                                                {
                                                    report.previous_report
                                                        .report_number
                                                }{' '}
                                                (Rev.{' '}
                                                {
                                                    report.previous_report
                                                        .revision_no
                                                }
                                                )
                                            </Link>
                                        </div>
                                    )}

                                    {report.revisions.map((rev) => (
                                        <div
                                            key={rev.id}
                                            className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3"
                                        >
                                            <Link
                                                href={`/ict-support/technical-reports/${rev.id}`}
                                                className="font-semibold text-ustp-navy hover:underline"
                                            >
                                                Newer Revision:{' '}
                                                {rev.report_number} (Rev.{' '}
                                                {rev.revision_no})
                                            </Link>
                                            <WorkflowStatusBadge
                                                status={rev.approval_status}
                                            />
                                        </div>
                                    ))}

                                    {report.audit_logs.map((log) => (
                                        <div
                                            key={log.id}
                                            className="rounded-xl border border-slate-100 bg-slate-50/70 p-3"
                                        >
                                            <div className="flex justify-between gap-2">
                                                <span className="font-semibold text-slate-800">
                                                    {log.action_taken}
                                                </span>
                                                <span className="text-[11px] text-slate-400">
                                                    {formatDateTime(
                                                        log.action_date,
                                                    )}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-[11px] text-slate-500">
                                                By {log.actor_name}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        </div>

                        <div className="space-y-6">
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-xs">
                                <h2 className="text-sm font-semibold text-ustp-navy">
                                    Attribution & Approval
                                </h2>
                                <dl className="mt-3 space-y-2.5">
                                    <div>
                                        <dt className="text-slate-400">
                                            Submitted By (Technician)
                                        </dt>
                                        <dd className="font-semibold text-slate-800">
                                            {report.submitted_by?.name ?? 'N/A'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-slate-400">
                                            Job Request Reference
                                        </dt>
                                        <dd className="font-semibold text-ustp-navy">
                                            <Link
                                                href={`/ict-support/requests/${jobRequest.id}`}
                                                className="hover:underline"
                                            >
                                                {jobRequest.form_number}
                                            </Link>
                                        </dd>
                                    </div>
                                    {report.approver && (
                                        <div>
                                            <dt className="text-slate-400">
                                                Reviewed By
                                            </dt>
                                            <dd className="text-slate-800">
                                                {report.approver.name} (
                                                {formatDateTime(
                                                    report.reviewed_at,
                                                )}
                                                )
                                            </dd>
                                        </div>
                                    )}
                                    {report.approver_remarks && (
                                        <div>
                                            <dt className="text-slate-400">
                                                Approver Remarks
                                            </dt>
                                            <dd className="text-slate-700">
                                                {report.approver_remarks}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            </section>

                            {report.inventory_item && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-xs">
                                    <div className="flex items-center gap-2">
                                        <Laptop className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Evaluated Equipment
                                        </h2>
                                    </div>
                                    <dl className="mt-3 space-y-2">
                                        <div>
                                            <dt className="text-slate-400">
                                                Item Name
                                            </dt>
                                            <dd className="font-semibold text-slate-800">
                                                {report.inventory_item.item_name}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-400">
                                                Property No.
                                            </dt>
                                            <dd className="text-slate-700">
                                                {
                                                    report.inventory_item
                                                        .property_no
                                                }
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-400">
                                                Current Inventory Condition
                                            </dt>
                                            <dd className="capitalize font-medium text-slate-800">
                                                {formatStatusLabel(
                                                    report.inventory_item
                                                        .condition,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                </section>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
