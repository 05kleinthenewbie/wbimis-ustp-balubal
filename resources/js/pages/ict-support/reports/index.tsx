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

const cardClass =
    'flex h-full flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

export default function IctSupportReportsIndex({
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

    const kpiCards = [
        {
            label: 'Total Requests',
            value: String(summary.total_requests),
            valueClass: 'text-[#1a1851] dark:text-white',
            subtext: `${summary.closed_requests} closed | ${summary.repair_requests} repairs`,
            accent: 'border-t-2 border-t-[#1a1851]',
        },
        {
            label: 'SLA Compliance Rate',
            value: `${summary.sla_compliance_rate}%`,
            valueClass: 'text-emerald-700 dark:text-emerald-400',
            subtext: `${summary.sla_within} compliant | ${summary.sla_overdue} overdue`,
            accent: 'border-t-2 border-t-emerald-600',
        },
        {
            label: 'Avg Working-Hours Response',
            value: `${summary.avg_response_working_hours}h`,
            valueClass: 'text-[#1a1851] dark:text-[#fcb315]',
            subtext: 'Official working-hours SLA',
            accent: 'border-t-2 border-t-[#fcb315]',
        },
        {
            label: 'Requestor Satisfaction',
            value:
                summary.average_rating !== null
                    ? `${summary.average_rating} / 5`
                    : 'N/A',
            valueClass: 'text-amber-600 dark:text-amber-400',
            subtext: `${summary.rated_count} rated requests`,
            accent: 'border-t-2 border-t-amber-500',
        },
        {
            label: '5-Day Temp Replacements',
            value: String(summary.temp_replacements),
            valueClass: 'text-slate-800 dark:text-slate-100',
            subtext: `${summary.sla_approaching} approaching deadline`,
            accent: 'border-t-2 border-t-slate-400',
        },
    ];

    const breakdownCards = [
        {
            title: 'Requests by Status',
            subtitle: 'Workflow distribution',
            emptyText: 'No status records found.',
            rows: breakdowns.byStatus.map((row) => ({
                key: row.label,
                label: formatStatusLabel(row.label),
                count: row.count,
            })),
        },
        {
            title: 'Requests by Service Category',
            subtitle: 'FM-USTP-ICT-001 categories',
            emptyText: 'No service category records found.',
            rows: breakdowns.byCategory.map((row) => ({
                key: row.label,
                label: row.label,
                count: row.count,
            })),
        },
        {
            title: 'Requests by Department',
            subtitle: 'Campus offices & units',
            emptyText: 'No departmental records found.',
            rows: breakdowns.byDepartment.map((row) => ({
                key: row.label,
                label: row.label,
                count: row.count,
            })),
        },
    ];

    return (
        <>
            <Head title="ICT Technical Support Reports" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8 dark:bg-slate-950 dark:text-slate-100">
                <div className="mx-auto max-w-7xl space-y-6">
                    {/* Header & Export Actions */}
                    <PageHeader
                        title="ICT Technical & Management Reports"
                        description={`Role-scoped service metrics, SLA compliance, defective equipment, and repair approval history (${isAdmin ? (campusScopeName && campusScopeName !== 'All Campuses' ? `${campusScopeName} Campus Requests` : 'All Campuses') : 'Assigned Technician Scope'}).`}
                        icon={FileBarChart2}
                        actions={
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-9 bg-white dark:bg-slate-900"
                                    asChild
                                >
                                    <a
                                        href={`/ict-support/reports/export?${buildQueryParams({ format: 'csv' })}`}
                                    >
                                        <Download className="mr-1.5 size-4" />
                                        Export CSV
                                    </a>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-9 bg-white dark:bg-slate-900"
                                    asChild
                                >
                                    <a
                                        href={`/ict-support/reports/export?${buildQueryParams({ format: 'excel' })}`}
                                    >
                                        <FileSpreadsheet className="mr-1.5 size-4" />
                                        Export Excel
                                    </a>
                                </Button>
                                <Button
                                    size="sm"
                                    className="h-9 bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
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
                    <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="date_from"
                                    className="text-xs font-medium text-slate-600 dark:text-slate-300"
                                >
                                    Date From
                                </Label>
                                <Input
                                    id="date_from"
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                    className="h-9 w-full"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="date_to"
                                    className="text-xs font-medium text-slate-600 dark:text-slate-300"
                                >
                                    Date To
                                </Label>
                                <Input
                                    id="date_to"
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                    className="h-9 w-full"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label className="text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Service Category
                                </Label>
                                <Select
                                    value={categoryId}
                                    onValueChange={setCategoryId}
                                >
                                    <SelectTrigger className="h-9 w-full">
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
                            <div className="space-y-1.5">
                                <Label className="text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Department
                                </Label>
                                <Select
                                    value={departmentId}
                                    onValueChange={setDepartmentId}
                                >
                                    <SelectTrigger className="h-9 w-full">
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
                            <div className="space-y-1.5">
                                <Label className="text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Workflow Status
                                </Label>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger className="h-9 w-full">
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

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3.5 text-xs text-slate-500 dark:border-slate-800">
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span>
                                    <span className="font-medium text-slate-700 dark:text-slate-300">
                                        Generated:
                                    </span>{' '}
                                    {formatDateTime(generatedAt)}
                                </span>
                                <span>
                                    <span className="font-medium text-slate-700 dark:text-slate-300">
                                        Period:
                                    </span>{' '}
                                    {filters.date_from} to {filters.date_to}
                                </span>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-9"
                                    onClick={resetFilters}
                                >
                                    <X className="mr-1 size-3.5" />
                                    Reset
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={applyFilters}
                                    className="h-9 bg-[#1a1851] px-4 text-white hover:bg-[#1a1851]/90"
                                >
                                    Generate Report
                                </Button>
                            </div>
                        </div>
                    </section>

                    {/* Executive Summary & SLA KPIs (5 Equal Cards) */}
                    <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        {kpiCards.map((card) => (
                            <div
                                key={card.label}
                                className={`flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900 ${card.accent}`}
                            >
                                <p className="min-h-8 text-xs leading-4 font-medium text-slate-500 dark:text-slate-400">
                                    {card.label}
                                </p>
                                <p
                                    className={`mt-2 text-2xl font-bold tracking-tight tabular-nums ${card.valueClass}`}
                                >
                                    {card.value}
                                </p>
                                <p className="mt-2 border-t border-slate-100 pt-2 text-[11px] text-slate-500 dark:border-slate-800">
                                    {card.subtext}
                                </p>
                            </div>
                        ))}
                    </section>

                    {/* Breakdowns (3 Equal Columns) */}
                    <section className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                        {breakdownCards.map((group) => (
                            <div key={group.title} className={cardClass}>
                                <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                    <div>
                                        <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                            {group.title}
                                        </h3>
                                        <p className="text-[11px] text-slate-500">
                                            {group.subtitle}
                                        </p>
                                    </div>
                                    <Badge
                                        variant="outline"
                                        className="shrink-0 tabular-nums"
                                    >
                                        {group.rows.length}
                                    </Badge>
                                </div>

                                {group.rows.length === 0 ? (
                                    <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                        {group.emptyText}
                                    </div>
                                ) : (
                                    <div className="flex-1 divide-y divide-slate-100 text-xs dark:divide-slate-800">
                                        {group.rows.map((row) => (
                                            <div
                                                key={row.key}
                                                className="flex items-center justify-between gap-3 py-2"
                                            >
                                                <span className="truncate font-medium text-slate-700 dark:text-slate-300">
                                                    {row.label}
                                                </span>
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 tabular-nums"
                                                >
                                                    {row.count}
                                                </Badge>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                    </section>

                    {/* Monthly & Annual Statistics (2 Symmetrical Columns) */}
                    <section className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <div className={cardClass}>
                            <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                <div>
                                    <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                        Monthly Service Statistics
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Submitted, completed, and closed volume
                                        per month
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className="shrink-0 tabular-nums"
                                >
                                    {monthlyStats.length}
                                </Badge>
                            </div>

                            {monthlyStats.length === 0 ? (
                                <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                    No monthly data in selected range.
                                </div>
                            ) : (
                                <div className="flex-1 overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                            <tr>
                                                <th className="py-2 pr-3">
                                                    Month
                                                </th>
                                                <th className="py-2 pr-3 text-right">
                                                    Submitted
                                                </th>
                                                <th className="py-2 pr-3 text-right">
                                                    Completed
                                                </th>
                                                <th className="py-2 text-right">
                                                    Closed
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {monthlyStats.map((m) => (
                                                <tr key={m.period}>
                                                    <td className="py-2.5 pr-3 font-medium text-slate-700 dark:text-slate-300">
                                                        {m.period}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {m.submitted}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {m.completed}
                                                    </td>
                                                    <td className="py-2.5 text-right font-semibold text-[#1a1851] tabular-nums dark:text-[#fcb315]">
                                                        {m.closed}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <div className={cardClass}>
                            <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                <div>
                                    <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                        Annual Service Statistics
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Yearly submission and resolution rollup
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className="shrink-0 tabular-nums"
                                >
                                    {annualStats.length}
                                </Badge>
                            </div>

                            {annualStats.length === 0 ? (
                                <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                    No annual data in selected range.
                                </div>
                            ) : (
                                <div className="flex-1 overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                            <tr>
                                                <th className="py-2 pr-3">
                                                    Year
                                                </th>
                                                <th className="py-2 pr-3 text-right">
                                                    Submitted
                                                </th>
                                                <th className="py-2 pr-3 text-right">
                                                    Completed
                                                </th>
                                                <th className="py-2 text-right">
                                                    Closed
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {annualStats.map((y) => (
                                                <tr key={y.year}>
                                                    <td className="py-2.5 pr-3 font-medium text-slate-700 dark:text-slate-300">
                                                        {y.year}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {y.submitted}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {y.completed}
                                                    </td>
                                                    <td className="py-2.5 text-right font-semibold text-[#1a1851] tabular-nums dark:text-[#fcb315]">
                                                        {y.closed}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </section>

                    {/* Technician Workload & Output (Dedicated Full-Width Card) */}
                    <section className={cardClass}>
                        <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                            <div>
                                <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                    Technician Workload & Output
                                </h3>
                                <p className="text-[11px] text-slate-500">
                                    Assigned volume, active tasks, and completed
                                    requests per technical staff member
                                </p>
                            </div>
                            <Badge
                                variant="outline"
                                className="shrink-0 tabular-nums"
                            >
                                {technicianWorkload.length}
                            </Badge>
                        </div>

                        {technicianWorkload.length === 0 ? (
                            <div className="flex items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                No assigned technicians in this range.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-slate-200 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                        <tr>
                                            <th className="py-2 pr-4">
                                                Technician
                                            </th>
                                            <th className="py-2 pr-4 text-right">
                                                Assigned
                                            </th>
                                            <th className="py-2 pr-4 text-right">
                                                Active
                                            </th>
                                            <th className="py-2 text-right">
                                                Completed
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {technicianWorkload.map((t) => (
                                            <tr key={t.name}>
                                                <td className="py-2.5 pr-4 font-medium text-slate-800 dark:text-slate-200">
                                                    {t.name}
                                                </td>
                                                <td className="py-2.5 pr-4 text-right tabular-nums">
                                                    {t.assigned}
                                                </td>
                                                <td className="py-2.5 pr-4 text-right text-amber-700 tabular-nums dark:text-amber-400">
                                                    {t.active}
                                                </td>
                                                <td className="py-2.5 text-right font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                    {t.completed}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>

                    {/* Repair Approval History & Defective Equipment (2 Symmetrical Columns) */}
                    <section className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <div className={cardClass}>
                            <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                <div>
                                    <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                        Repair Approval History
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Submitted technical repair reports and
                                        decisions
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className="shrink-0 tabular-nums"
                                >
                                    {repairApprovalHistory.length}
                                </Badge>
                            </div>

                            {repairApprovalHistory.length === 0 ? (
                                <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                    No technical repair reports in this period.
                                </div>
                            ) : (
                                <div className="flex-1 overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                            <tr>
                                                <th className="py-2 pr-3">
                                                    Report
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Equipment
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Status
                                                </th>
                                                <th className="py-2 text-right">
                                                    Approver
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {repairApprovalHistory.map(
                                                (rep) => (
                                                    <tr key={rep.id}>
                                                        <td className="py-2.5 pr-3 font-medium whitespace-nowrap text-slate-800 dark:text-slate-200">
                                                            {rep.report_number}{' '}
                                                            (Rev{' '}
                                                            {rep.revision_no})
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-slate-600 dark:text-slate-300">
                                                            {rep.equipment}
                                                        </td>
                                                        <td className="py-2.5 pr-3">
                                                            <Badge variant="outline">
                                                                {formatStatusLabel(
                                                                    rep.approval_status,
                                                                )}
                                                            </Badge>
                                                        </td>
                                                        <td className="py-2.5 text-right whitespace-nowrap text-slate-600 dark:text-slate-300">
                                                            {rep.approver ??
                                                                'Pending'}
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <div className={cardClass}>
                            <div className="mb-4 flex items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                <div>
                                    <h3 className="text-sm font-semibold text-[#1a1851] dark:text-slate-100">
                                        Defective Equipment & Repair History
                                        Summary
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Linked equipment condition and repair
                                        outcomes
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className="shrink-0 tabular-nums"
                                >
                                    {defectiveSummary.length}
                                </Badge>
                            </div>

                            {defectiveSummary.length === 0 ? (
                                <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-slate-200 py-8 text-xs text-slate-400 dark:border-slate-800">
                                    No defective equipment linked in this
                                    period.
                                </div>
                            ) : (
                                <div className="flex-1 overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                            <tr>
                                                <th className="py-2 pr-3">
                                                    Request
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Equipment
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Repair
                                                </th>
                                                <th className="py-2 text-right">
                                                    Condition
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {defectiveSummary.map((def) => (
                                                <tr key={def.id}>
                                                    <td className="py-2.5 pr-3 font-medium whitespace-nowrap text-slate-800 dark:text-slate-200">
                                                        {def.form_number ??
                                                            'N/A'}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-slate-600 dark:text-slate-300">
                                                        {def.item_name ?? 'N/A'}{' '}
                                                        (
                                                        {def.property_no ??
                                                            'N/A'}
                                                        )
                                                    </td>
                                                    <td className="py-2.5 pr-3">
                                                        <Badge variant="outline">
                                                            {formatStatusLabel(
                                                                def.repair_status,
                                                            )}
                                                        </Badge>
                                                    </td>
                                                    <td className="py-2.5 text-right whitespace-nowrap text-slate-600 dark:text-slate-300">
                                                        {formatStatusLabel(
                                                            def.condition ??
                                                                'N/A',
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </section>
                </div>
            </div>
        </>
    );
}
