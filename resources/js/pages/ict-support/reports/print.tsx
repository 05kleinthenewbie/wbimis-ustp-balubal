import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatStatusLabel } from '@/lib/ict-support';
import type { IctSupportReportData } from '@/types';

export default function IctSupportReportPrint({
    generatedAt,
    campusScopeName,
    filters,
    summary,
    breakdowns,
    technicianWorkload,
    defectiveSummary,
    repairApprovalHistory,
    monthlyStats,
    annualStats,
    isAdmin,
}: IctSupportReportData) {
    const campusTitle =
        campusScopeName && campusScopeName !== 'All Campuses'
            ? `${campusScopeName} Campus`
            : 'All Campuses';

    return (
        <>
            <Head title="Printable ICT Support Report" />

            <div className="mx-auto max-w-5xl bg-white p-8 text-slate-900 print:p-0">
                <div className="mb-6 flex items-start justify-between border-b-2 border-[#1a1851] pb-4">
                    <div>
                        <p className="text-xs font-bold tracking-wider text-[#1a1851] uppercase">
                            University of Science and Technology of Southern
                            Philippines - {campusTitle}
                        </p>
                        <h1 className="mt-1 text-2xl font-bold text-[#1a1851]">
                            ICT Technical Support & Services Report
                        </h1>
                        <p className="mt-1 text-xs text-slate-600">
                            Reference: DPM-USTP-ICT-001 Rev 00 | Scope:{' '}
                            {isAdmin
                                ? `${campusTitle} Requests`
                                : 'Assigned Technician Scope'}
                        </p>
                    </div>

                    <div className="text-right text-xs text-slate-600">
                        <p>
                            <span className="font-semibold">Period:</span>{' '}
                            {filters.date_from} to {filters.date_to}
                        </p>
                        <p>
                            <span className="font-semibold">Generated:</span>{' '}
                            {formatDateTime(generatedAt)}
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => window.print()}
                            className="mt-2 bg-[#1a1851] text-white print:hidden"
                        >
                            <Printer className="mr-1.5 size-4" />
                            Print / Save as PDF
                        </Button>
                    </div>
                </div>

                {/* Executive Summary */}
                <section className="mb-6">
                    <h2 className="mb-2 text-sm font-bold text-[#1a1851] uppercase">
                        1. Executive & Working-Hours SLA Summary
                    </h2>
                    <div className="grid grid-cols-3 gap-3 text-xs sm:grid-cols-6">
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">Total Requests</p>
                            <p className="text-lg font-bold">
                                {summary.total_requests}
                            </p>
                        </div>
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">Closed</p>
                            <p className="text-lg font-bold">
                                {summary.closed_requests}
                            </p>
                        </div>
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">Repairs</p>
                            <p className="text-lg font-bold">
                                {summary.repair_requests}
                            </p>
                        </div>
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">SLA Compliance</p>
                            <p className="text-lg font-bold">
                                {summary.sla_compliance_rate}%
                            </p>
                        </div>
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">Avg Resp Hours</p>
                            <p className="text-lg font-bold">
                                {summary.avg_response_working_hours}h
                            </p>
                        </div>
                        <div className="rounded border border-slate-200 p-2.5">
                            <p className="text-slate-500">Avg Rating</p>
                            <p className="text-lg font-bold">
                                {summary.average_rating ?? 'N/A'}
                            </p>
                        </div>
                    </div>
                </section>

                {/* Status, Category, Department */}
                <section className="mb-6 grid grid-cols-3 gap-4 text-xs">
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            By Status
                        </h3>
                        {breakdowns.byStatus.map((row) => (
                            <div
                                key={row.label}
                                className="flex justify-between py-0.5"
                            >
                                <span>{formatStatusLabel(row.label)}</span>
                                <span className="font-semibold">
                                    {row.count}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            By Category
                        </h3>
                        {breakdowns.byCategory.map((row) => (
                            <div
                                key={row.label}
                                className="flex justify-between py-0.5"
                            >
                                <span>{row.label}</span>
                                <span className="font-semibold">
                                    {row.count}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            By Department
                        </h3>
                        {breakdowns.byDepartment.map((row) => (
                            <div
                                key={row.label}
                                className="flex justify-between py-0.5"
                            >
                                <span>{row.label}</span>
                                <span className="font-semibold">
                                    {row.count}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Monthly & Annual */}
                <section className="mb-6 grid grid-cols-2 gap-4 text-xs">
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            Monthly Statistics
                        </h3>
                        <table className="w-full text-left">
                            <thead>
                                <tr className="border-b border-slate-200">
                                    <th className="py-1">Month</th>
                                    <th className="py-1">Submitted</th>
                                    <th className="py-1">Completed</th>
                                    <th className="py-1">Closed</th>
                                </tr>
                            </thead>
                            <tbody>
                                {monthlyStats.map((m) => (
                                    <tr key={m.period}>
                                        <td className="py-1">{m.period}</td>
                                        <td className="py-1">{m.submitted}</td>
                                        <td className="py-1">{m.completed}</td>
                                        <td className="py-1">{m.closed}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            Annual Statistics & Technician Workload
                        </h3>
                        <table className="mb-3 w-full text-left">
                            <thead>
                                <tr className="border-b border-slate-200">
                                    <th className="py-1">Year</th>
                                    <th className="py-1">Submitted</th>
                                    <th className="py-1">Completed</th>
                                    <th className="py-1">Closed</th>
                                </tr>
                            </thead>
                            <tbody>
                                {annualStats.map((y) => (
                                    <tr key={y.year}>
                                        <td className="py-1">{y.year}</td>
                                        <td className="py-1">{y.submitted}</td>
                                        <td className="py-1">{y.completed}</td>
                                        <td className="py-1">{y.closed}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {technicianWorkload.map((t) => (
                            <div
                                key={t.name}
                                className="flex justify-between border-t border-slate-100 py-1"
                            >
                                <span>{t.name}</span>
                                <span>
                                    {t.assigned} assigned / {t.completed}{' '}
                                    completed
                                </span>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Repair Approvals & Defective Equipment */}
                <section className="grid grid-cols-2 gap-4 text-xs">
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            Repair Approval History (
                            {repairApprovalHistory.length})
                        </h3>
                        {repairApprovalHistory.map((r) => (
                            <div
                                key={r.id}
                                className="flex justify-between border-t border-slate-100 py-1"
                            >
                                <span>
                                    {r.report_number} ({r.equipment})
                                </span>
                                <span className="font-semibold">
                                    {formatStatusLabel(r.approval_status)}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="rounded border border-slate-200 p-3">
                        <h3 className="mb-2 font-bold text-[#1a1851]">
                            Defective Equipment Summary (
                            {defectiveSummary.length})
                        </h3>
                        {defectiveSummary.map((d) => (
                            <div
                                key={d.id}
                                className="flex justify-between border-t border-slate-100 py-1"
                            >
                                <span>
                                    {d.form_number ?? 'N/A'} -{' '}
                                    {d.item_name ?? 'N/A'}
                                </span>
                                <span>
                                    {formatStatusLabel(d.repair_status)}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}
