import { Head, router } from '@inertiajs/react';
import {
    Download,
    FileBarChart2,
    FileSpreadsheet,
    Printer,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime, formatStatusLabel } from '@/lib/ict-support';
import type { IctSupportReportData } from '@/types';

type Props = IctSupportReportData & {
    categories: { id: number; name: string }[];
    departments: { id: number; name: string }[];
    statuses: string[];
};

export default function IctSupportReportsIndex({
    generatedAt,
    filters,
    summary,
    breakdowns,
    technicianWorkload,
    defectiveSummary,
    repairApprovalHistory,
    monthlyStats,
    annualStats,
    categories,
    departments,
    statuses,
    isAdmin,
}: Props) {
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const [categoryId, setCategoryId] = useState(filters.category_id || 'all');
    const [departmentId, setDepartmentId] = useState(
        filters.department_id || 'all',
    );
    const [status, setStatus] = useState(filters.status || 'all');

    function buildQueryParams(extra?: Record<string, string>) {
        const params = new URLSearchParams();

        if (dateFrom) {
            params.set('date_from', dateFrom);
        }

        if (dateTo) {
            params.set('date_to', dateTo);
        }

        if (categoryId && categoryId !== 'all') {
            params.set('category_id', categoryId);
        }

        if (departmentId && departmentId !== 'all') {
            params.set('department_id', departmentId);
        }

        if (status && status !== 'all') {
            params.set('status', status);
        }

        if (extra) {
            for (const [k, v] of Object.entries(extra)) {
                params.set(k, v);
            }
        }

        return params.toString();
    }

    function applyFilters() {
        router.get(
            '/ict-support/reports',
            {
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
                category_id: categoryId !== 'all' ? categoryId : undefined,
                department_id:
                    departmentId !== 'all' ? departmentId : undefined,
                status: status !== 'all' ? status : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function resetFilters() {
        router.get('/ict-support/reports');
    }

    return (
        <>
            <Head title="ICT Technical Support Reports" />

            <div className="space-y-6 p-4 sm:p-6">
                <PageHeader
                    title="ICT Technical & Management Reports"
                    description={`Role-scoped service metrics, SLA compliance, defective equipment, and repair approval history (${isAdmin ? 'All Campus Requests' : 'Assigned Technician Scope'}).`}
                    icon={FileBarChart2}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={`/ict-support/reports/export?${buildQueryParams({ format: 'csv' })}`}
                                >
                                    <Download className="mr-1.5 size-4" />
                                    Export CSV
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={`/ict-support/reports/export?${buildQueryParams({ format: 'excel' })}`}
                                >
                                    <FileSpreadsheet className="mr-1.5 size-4" />
                                    Export Excel
                                </a>
                            </Button>
                            <Button
                                size="sm"
                                className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                                asChild
                            >
                                <a
                                    href={`/ict-support/reports/print?${buildQueryParams()}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Printer className="mr-1.5 size-4" />
                                    Print / Save PDF
                                </a>
                            </Button>
                        </div>
                    }
                />

                {/* Filter Controls */}
                <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="space-y-1">
                            <Label htmlFor="date_from" className="text-xs">
                                Date From
                            </Label>
                            <Input
                                id="date_from"
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="date_to" className="text-xs">
                                Date To
                            </Label>
                            <Input
                                id="date_to"
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Service Category</Label>
                            <Select
                                value={categoryId}
                                onValueChange={setCategoryId}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="All categories" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Categories
                                    </SelectItem>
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
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Department</Label>
                            <Select
                                value={departmentId}
                                onValueChange={setDepartmentId}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="All departments" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Departments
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
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Workflow Status</Label>
                            <Select value={status} onValueChange={setStatus}>
                                <SelectTrigger>
                                    <SelectValue placeholder="All statuses" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Statuses
                                    </SelectItem>
                                    {statuses.map((st) => (
                                        <SelectItem key={st} value={st}>
                                            {formatStatusLabel(st)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-800">
                        <span>
                            Generated: {formatDateTime(generatedAt)} | Period:{' '}
                            {filters.date_from} to {filters.date_to}
                        </span>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={resetFilters}
                            >
                                <X className="mr-1 size-3.5" />
                                Reset
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                onClick={applyFilters}
                                className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                            >
                                Generate Report
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Executive Summary & SLA KPIs */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p className="text-xs text-slate-500">Total Requests</p>
                        <p className="mt-1 text-2xl font-bold text-[#1a1851] dark:text-white">
                            {summary.total_requests}
                        </p>
                        <p className="mt-1 text-[11px] text-slate-500">
                            {summary.closed_requests} closed |{' '}
                            {summary.repair_requests} repairs
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p className="text-xs text-slate-500">
                            SLA Compliance Rate
                        </p>
                        <p className="mt-1 text-2xl font-bold text-emerald-700">
                            {summary.sla_compliance_rate}%
                        </p>
                        <p className="mt-1 text-[11px] text-slate-500">
                            {summary.sla_within} compliant /{' '}
                            {summary.sla_overdue} overdue
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p className="text-xs text-slate-500">
                            Avg Working-Hours Response
                        </p>
                        <p className="mt-1 text-2xl font-bold text-[#1a1851] dark:text-[#fcb315]">
                            {summary.avg_response_working_hours}h
                        </p>
                        <p className="mt-1 text-[11px] text-slate-500">
                            Official working-hours SLA
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p className="text-xs text-slate-500">
                            Requestor Satisfaction
                        </p>
                        <p className="mt-1 text-2xl font-bold text-amber-600">
                            {summary.average_rating !== null
                                ? `${summary.average_rating} / 5`
                                : 'N/A'}
                        </p>
                        <p className="mt-1 text-[11px] text-slate-500">
                            {summary.rated_count} rated requests
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p className="text-xs text-slate-500">
                            5-Day Temp Replacements
                        </p>
                        <p className="mt-1 text-2xl font-bold text-slate-800 dark:text-slate-100">
                            {summary.temp_replacements}
                        </p>
                        <p className="mt-1 text-[11px] text-slate-500">
                            {summary.sla_approaching} approaching deadline
                        </p>
                    </div>
                </div>

                {/* Breakdown Tables */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by Status
                        </h3>
                        <div className="space-y-2 text-xs">
                            {breakdowns.byStatus.length === 0 ? (
                                <p className="text-slate-500">No records.</p>
                            ) : (
                                breakdowns.byStatus.map((row) => (
                                    <div
                                        key={row.label}
                                        className="flex items-center justify-between border-b border-slate-100 py-1.5 dark:border-slate-800"
                                    >
                                        <span>
                                            {formatStatusLabel(row.label)}
                                        </span>
                                        <Badge variant="outline">
                                            {row.count}
                                        </Badge>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by Service Category
                        </h3>
                        <div className="space-y-2 text-xs">
                            {breakdowns.byCategory.length === 0 ? (
                                <p className="text-slate-500">No records.</p>
                            ) : (
                                breakdowns.byCategory.map((row) => (
                                    <div
                                        key={row.label}
                                        className="flex items-center justify-between border-b border-slate-100 py-1.5 dark:border-slate-800"
                                    >
                                        <span>{row.label}</span>
                                        <Badge variant="outline">
                                            {row.count}
                                        </Badge>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by Department
                        </h3>
                        <div className="space-y-2 text-xs">
                            {breakdowns.byDepartment.length === 0 ? (
                                <p className="text-slate-500">No records.</p>
                            ) : (
                                breakdowns.byDepartment.map((row) => (
                                    <div
                                        key={row.label}
                                        className="flex items-center justify-between border-b border-slate-100 py-1.5 dark:border-slate-800"
                                    >
                                        <span>{row.label}</span>
                                        <Badge variant="outline">
                                            {row.count}
                                        </Badge>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>

                {/* Monthly & Annual Statistics */}
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Monthly Service Statistics
                        </h3>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                                    <tr>
                                        <th className="py-2 pr-3">Month</th>
                                        <th className="py-2 pr-3">Submitted</th>
                                        <th className="py-2 pr-3">Completed</th>
                                        <th className="py-2">Closed</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {monthlyStats.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="py-4 text-center text-slate-500"
                                            >
                                                No monthly data in selected
                                                range.
                                            </td>
                                        </tr>
                                    ) : (
                                        monthlyStats.map((m) => (
                                            <tr key={m.period}>
                                                <td className="py-2 pr-3 font-medium">
                                                    {m.period}
                                                </td>
                                                <td className="py-2 pr-3">
                                                    {m.submitted}
                                                </td>
                                                <td className="py-2 pr-3">
                                                    {m.completed}
                                                </td>
                                                <td className="py-2">
                                                    {m.closed}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Annual Service Statistics & Technician Workload
                        </h3>
                        <div className="mb-4 overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                                    <tr>
                                        <th className="py-2 pr-3">Year</th>
                                        <th className="py-2 pr-3">Submitted</th>
                                        <th className="py-2 pr-3">Completed</th>
                                        <th className="py-2">Closed</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {annualStats.map((y) => (
                                        <tr key={y.year}>
                                            <td className="py-2 pr-3 font-medium">
                                                {y.year}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {y.submitted}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {y.completed}
                                            </td>
                                            <td className="py-2">
                                                {y.closed}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <h4 className="mb-2 text-xs font-semibold text-slate-600 uppercase">
                            Technician Output
                        </h4>
                        <div className="space-y-1.5 text-xs">
                            {technicianWorkload.length === 0 ? (
                                <p className="text-slate-500">
                                    No assigned technicians in this range.
                                </p>
                            ) : (
                                technicianWorkload.map((t) => (
                                    <div
                                        key={t.name}
                                        className="flex items-center justify-between border-b border-slate-100 py-1 dark:border-slate-800"
                                    >
                                        <span className="font-medium">
                                            {t.name}
                                        </span>
                                        <span className="text-slate-600 dark:text-slate-300">
                                            {t.assigned} assigned | {t.active}{' '}
                                            active | {t.completed} completed
                                        </span>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>

                {/* Repair Approval History & Defective Equipment */}
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Repair Approval History
                        </h3>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                                    <tr>
                                        <th className="py-2 pr-3">Report</th>
                                        <th className="py-2 pr-3">Equipment</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2">Approver</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {repairApprovalHistory.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="py-4 text-center text-slate-500"
                                            >
                                                No technical repair reports in
                                                this period.
                                            </td>
                                        </tr>
                                    ) : (
                                        repairApprovalHistory.map((rep) => (
                                            <tr key={rep.id}>
                                                <td className="py-2 pr-3 font-medium">
                                                    {rep.report_number} (Rev{' '}
                                                    {rep.revision_no})
                                                </td>
                                                <td className="py-2 pr-3">
                                                    {rep.equipment}
                                                </td>
                                                <td className="py-2 pr-3">
                                                    <Badge variant="outline">
                                                        {formatStatusLabel(
                                                            rep.approval_status,
                                                        )}
                                                    </Badge>
                                                </td>
                                                <td className="py-2">
                                                    {rep.approver ?? 'Pending'}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 className="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Defective Equipment & Repair History Summary
                        </h3>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                                    <tr>
                                        <th className="py-2 pr-3">Request</th>
                                        <th className="py-2 pr-3">Equipment</th>
                                        <th className="py-2 pr-3">Repair</th>
                                        <th className="py-2">Condition</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {defectiveSummary.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="py-4 text-center text-slate-500"
                                            >
                                                No defective equipment linked in
                                                this period.
                                            </td>
                                        </tr>
                                    ) : (
                                        defectiveSummary.map((def) => (
                                            <tr key={def.id}>
                                                <td className="py-2 pr-3 font-medium">
                                                    {def.form_number ?? 'N/A'}
                                                </td>
                                                <td className="py-2 pr-3">
                                                    {def.item_name ?? 'N/A'} (
                                                    {def.property_no ?? 'N/A'})
                                                </td>
                                                <td className="py-2 pr-3">
                                                    {formatStatusLabel(
                                                        def.repair_status,
                                                    )}
                                                </td>
                                                <td className="py-2">
                                                    {formatStatusLabel(
                                                        def.condition ?? 'N/A',
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
