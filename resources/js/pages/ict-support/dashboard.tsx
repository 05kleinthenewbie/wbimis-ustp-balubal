import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    CheckCircle2,
    Clock,
    FileBarChart2,
    FileCheck2,
    Hammer,
    Inbox,
    LayoutDashboard,
    Settings,
    ShieldCheck,
    SlidersHorizontal,
    Timer,
    UserCheck,
    Wrench,
} from 'lucide-react';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatStatusLabel } from '@/lib/ict-support';
import type { IctDashboardProps } from '@/types';

const STATUS_BAR_COLORS: Record<string, string> = {
    incoming: 'bg-amber-500',
    needs_info: 'bg-orange-500',
    evaluated: 'bg-indigo-500',
    assigned: 'bg-sky-500',
    in_progress: 'bg-[#1a1851]',
    completed: 'bg-teal-500',
    pending_verification: 'bg-purple-500',
    reopened: 'bg-rose-500',
    verified: 'bg-emerald-500',
    report_pending: 'bg-[#fcb315]',
    repair_approved: 'bg-emerald-600',
    closed: 'bg-slate-600',
    rejected: 'bg-rose-700',
};

export default function IctSupportDashboard({
    roleScope,
    campusName,
    kpis,
    charts,
    slaWatchlist,
    can,
}: IctDashboardProps) {
    const scopeLabel =
        roleScope === 'admin'
            ? `${campusName ? `${campusName} Campus` : 'All Campuses'} - ICT Technical Support & Services overview`
            : roleScope === 'technician'
              ? `${campusName ? `${campusName} Campus - ` : ''}Your assigned technical tasks, personal requests, and SLA status`
              : 'Your submitted ICT technical support requests and verification queue';

    const maxStatusCount = Math.max(
        1,
        ...charts.byStatus.map((item) => item.count),
    );
    const maxCategoryCount = Math.max(
        1,
        ...charts.byCategory.map((item) => item.count),
    );
    const maxDeptCount = Math.max(
        1,
        ...charts.byDepartment.map((item) => item.count),
    );
    const maxTrendCount = Math.max(
        1,
        ...charts.monthlyTrends.flatMap((m) => [
            m.submitted,
            m.completed,
            m.closed,
        ]),
    );
    const maxWorkloadCount = Math.max(
        1,
        ...charts.technicianWorkload.map((t) => t.active + t.completed),
    );

    const isRequesterScope = roleScope === 'requester';

    const kpiCards = [
        {
            label: 'Total Requests',
            value: kpis.total_requests,
            icon: Inbox,
            tone: 'text-[#1a1851] bg-[#1a1851]/8',
            href: '/ict-support/requests',
            highlight: null as 'warning' | 'danger' | null,
        },
        {
            label: 'Pending / Needs Info',
            value: kpis.pending_requests,
            icon: Clock,
            tone: 'text-amber-700 bg-amber-50',
            href: can.viewIncoming
                ? '/ict-support/incoming'
                : '/ict-support/requests',
            highlight: kpis.pending_requests > 0 ? ('warning' as const) : null,
        },
        ...(isRequesterScope
            ? [
                  {
                      label: 'Queued for Dispatch',
                      value:
                          kpis.awaiting_evaluation + kpis.awaiting_assignment,
                      icon: SlidersHorizontal,
                      tone: 'text-indigo-700 bg-indigo-50',
                      href: '/ict-support/requests',
                      highlight: null as 'warning' | 'danger' | null,
                  },
              ]
            : [
                  {
                      label: 'Awaiting Evaluation',
                      value: kpis.awaiting_evaluation,
                      icon: SlidersHorizontal,
                      tone: 'text-indigo-700 bg-indigo-50',
                      href: can.evaluatePriority
                          ? '/ict-support/priority-evaluation'
                          : '/ict-support/requests',
                      highlight:
                          kpis.awaiting_evaluation > 0
                              ? ('warning' as const)
                              : null,
                  },
                  {
                      label: 'Awaiting Assignment',
                      value: kpis.awaiting_assignment,
                      icon: UserCheck,
                      tone: 'text-sky-700 bg-sky-50',
                      href: can.assignStaff
                          ? '/ict-support/staff-assignment'
                          : '/ict-support/requests',
                      highlight:
                          kpis.awaiting_assignment > 0
                              ? ('warning' as const)
                              : null,
                  },
              ]),
        {
            label: 'In Progress',
            value: kpis.in_progress,
            icon: Wrench,
            tone: 'text-blue-700 bg-blue-50',
            href: can.viewTechnicalServices
                ? '/ict-support/technical-services'
                : '/ict-support/requests',
            highlight: null as 'warning' | 'danger' | null,
        },
        {
            label: 'Awaiting Verification',
            value: kpis.awaiting_verification,
            icon: CheckCircle2,
            tone: 'text-purple-700 bg-purple-50',
            href: '/ict-support/verification-feedback',
            highlight:
                isRequesterScope && kpis.awaiting_verification > 0
                    ? ('warning' as const)
                    : null,
        },
        {
            label: 'Completed Services',
            value: kpis.completed_requests,
            icon: FileCheck2,
            tone: 'text-teal-700 bg-teal-50',
            href: '/ict-support/verification-feedback',
            highlight: null as 'warning' | 'danger' | null,
        },
        {
            label: 'Closed Requests',
            value: kpis.closed_requests,
            icon: Archive,
            tone: 'text-slate-700 bg-slate-100',
            href: '/ict-support/closed',
            highlight: null as 'warning' | 'danger' | null,
        },
        ...(!isRequesterScope
            ? [
                  {
                      label: 'Repair Approvals',
                      value: kpis.repair_approval_pending,
                      icon: ShieldCheck,
                      tone: 'text-amber-800 bg-amber-100/70',
                      href: can.approveRepairs
                          ? '/ict-support/repair-approvals'
                          : '/ict-support/technical-reports',
                      highlight:
                          kpis.repair_approval_pending > 0
                              ? ('warning' as const)
                              : null,
                  },
              ]
            : []),
        {
            label: 'Overdue (SLA)',
            value: kpis.overdue_requests,
            icon: AlertTriangle,
            tone:
                kpis.overdue_requests > 0
                    ? 'text-rose-700 bg-rose-50'
                    : 'text-emerald-700 bg-emerald-50',
            href: '/ict-support/requests',
            highlight: kpis.overdue_requests > 0 ? ('danger' as const) : null,
        },
        ...(!isRequesterScope
            ? [
                  {
                      label: 'Under Repair Equip.',
                      value: kpis.equipment_under_repair,
                      icon: Hammer,
                      tone: 'text-orange-700 bg-orange-50',
                      href: '/inventory/under-repair',
                      highlight: null as 'warning' | 'danger' | null,
                  },
                  {
                      label: 'Linked Defective',
                      value: kpis.defective_linked_equipment,
                      icon: AlertTriangle,
                      tone: 'text-rose-700 bg-rose-50',
                      href: '/inventory/defective',
                      highlight: null as 'warning' | 'danger' | null,
                  },
              ]
            : []),
    ];

    return (
        <>
            <Head title="ICT Support Dashboard" />

            <div className="space-y-6 p-4 sm:p-6">
                <PageHeader
                    title="ICT Technical Support Dashboard"
                    description={`${scopeLabel} (DPM-USTP-ICT-001 Rev 00)`}
                    icon={LayoutDashboard}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {roleScope === 'admin' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                >
                                    <Link href="/admin/settings">
                                        <Settings className="mr-1.5 size-4" />
                                        SLA & Catalog
                                    </Link>
                                </Button>
                            )}
                            {can.viewReports && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                >
                                    <Link href="/ict-support/reports">
                                        <FileBarChart2 className="mr-1.5 size-4" />
                                        Reports & Export
                                    </Link>
                                </Button>
                            )}
                            <Button
                                size="sm"
                                className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                                asChild
                            >
                                <Link href="/ict-support/requests/create">
                                    Submit Job Request
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {/* Role-Scoped KPI Cards */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {kpiCards.map((card) => {
                        const Icon = card.icon;
                        const cardBorder =
                            card.highlight === 'danger'
                                ? 'border-rose-300 ring-1 ring-rose-200'
                                : card.highlight === 'warning'
                                  ? 'border-amber-300 ring-1 ring-amber-200'
                                  : 'border-slate-200 dark:border-slate-800';

                        return (
                            <Link
                                key={card.label}
                                href={card.href}
                                className={`group relative flex items-center justify-between overflow-hidden rounded-xl border bg-white p-4 shadow-xs transition hover:-translate-y-0.5 hover:border-[#fcb315] hover:shadow-sm dark:bg-slate-900 ${cardBorder}`}
                            >
                                <div className="absolute inset-x-0 top-0 h-0.5 bg-[#fcb315]/85" />
                                <div className="min-w-0 pr-2">
                                    <p className="truncate text-xs font-medium text-slate-500">
                                        {card.label}
                                    </p>
                                    <p className="mt-1 text-2xl font-bold text-[#1a1851] dark:text-white">
                                        {card.value}
                                    </p>
                                </div>
                                <div
                                    className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${card.tone}`}
                                >
                                    <Icon className="size-5" />
                                </div>
                            </Link>
                        );
                    })}
                </div>

                {/* Working-Hours SLA Watchlist */}
                <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <Timer className="size-4 text-[#1a1851] dark:text-[#fcb315]" />
                            <h2 className="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                Official Working-Hours SLA Watchlist (24h
                                Response & 5-Day Temp Replacement)
                            </h2>
                        </div>
                        <div className="flex items-center gap-2 text-xs">
                            <Badge
                                variant="outline"
                                className="border-rose-300 bg-rose-50 text-rose-700"
                            >
                                {kpis.overdue_requests} Overdue
                            </Badge>
                            <Badge
                                variant="outline"
                                className="border-amber-300 bg-amber-50 text-amber-800"
                            >
                                {kpis.approaching_sla} Approaching SLA
                            </Badge>
                        </div>
                    </div>

                    {slaWatchlist.length === 0 ? (
                        <p className="rounded-lg border border-dashed border-slate-200 py-6 text-center text-xs text-slate-500 dark:border-slate-800">
                            All active requests are currently within official
                            working-hours SLA thresholds.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-100 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800">
                                        <th className="py-2 pr-3">Request</th>
                                        <th className="py-2 pr-3">Scope</th>
                                        <th className="py-2 pr-3">Priority</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2 pr-3">
                                            Working Hours
                                        </th>
                                        <th className="py-2 pr-3">SLA State</th>
                                        <th className="py-2">Due Reference</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {slaWatchlist.map((item) => (
                                        <tr key={item.id}>
                                            <td className="py-2.5 pr-3 font-semibold text-[#1a1851] dark:text-[#fcb315]">
                                                <Link
                                                    href={`/ict-support/requests/${item.id}`}
                                                    className="hover:underline"
                                                >
                                                    {item.form_number}
                                                </Link>
                                            </td>
                                            <td className="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                                <div>{item.requester_name}</div>
                                                {item.department_name && (
                                                    <div className="text-[11px] text-slate-500">
                                                        {item.department_name}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <PriorityBadge
                                                    priority={
                                                        item.priority_level
                                                    }
                                                />
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <WorkflowStatusBadge
                                                    status={item.status}
                                                />
                                            </td>
                                            <td className="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                                <div>
                                                    {item.elapsed_working_hours.toFixed(
                                                        1,
                                                    )}
                                                    h elapsed
                                                </div>
                                                <div className="text-[11px] text-slate-500">
                                                    {item.remaining_working_hours.toFixed(
                                                        1,
                                                    )}
                                                    h left
                                                </div>
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <div className="flex flex-wrap gap-1">
                                                    {item.is_overdue && (
                                                        <Badge className="bg-rose-600 text-white">
                                                            Overdue
                                                        </Badge>
                                                    )}
                                                    {!item.is_overdue &&
                                                        item.is_approaching && (
                                                            <Badge className="bg-[#fcb315] text-[#1a1851]">
                                                                Approaching
                                                            </Badge>
                                                        )}
                                                    {item.needs_temp_replacement && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-amber-400 text-amber-800"
                                                        >
                                                            5-Day Temp Unit
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-2.5 text-slate-500">
                                                {formatDateTime(item.due_at)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                {/* Charts Grid */}
                <div className="grid gap-6 lg:grid-cols-2">
                    {/* Monthly Trends */}
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="mb-4 flex items-center justify-between">
                            <div>
                                <h2 className="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    6-Month Service Volume & Completion Trend
                                </h2>
                                <p className="text-xs text-slate-500">
                                    Submitted vs Completed vs Closed per month
                                </p>
                            </div>
                            <div className="flex items-center gap-3 text-[11px]">
                                <span className="inline-flex items-center gap-1">
                                    <span className="size-2.5 rounded-xs bg-[#1a1851]" />
                                    Submitted
                                </span>
                                <span className="inline-flex items-center gap-1">
                                    <span className="size-2.5 rounded-xs bg-[#fcb315]" />
                                    Completed
                                </span>
                                <span className="inline-flex items-center gap-1">
                                    <span className="size-2.5 rounded-xs bg-emerald-600" />
                                    Closed
                                </span>
                            </div>
                        </div>

                        <div className="grid h-44 grid-cols-6 items-end gap-3 border-b border-slate-100 pt-4 pb-2 dark:border-slate-800">
                            {charts.monthlyTrends.map((m) => (
                                <div
                                    key={m.month}
                                    className="flex h-full flex-col items-center justify-end gap-1.5"
                                >
                                    <div className="flex h-full w-full items-end justify-center gap-1">
                                        <div
                                            title={`Submitted: ${m.submitted}`}
                                            style={{
                                                height: `${Math.max(4, Math.round((m.submitted / maxTrendCount) * 100))}%`,
                                            }}
                                            className="w-2.5 rounded-t-xs bg-[#1a1851]"
                                        />
                                        <div
                                            title={`Completed: ${m.completed}`}
                                            style={{
                                                height: `${Math.max(4, Math.round((m.completed / maxTrendCount) * 100))}%`,
                                            }}
                                            className="w-2.5 rounded-t-xs bg-[#fcb315]"
                                        />
                                        <div
                                            title={`Closed: ${m.closed}`}
                                            style={{
                                                height: `${Math.max(4, Math.round((m.closed / maxTrendCount) * 100))}%`,
                                            }}
                                            className="w-2.5 rounded-t-xs bg-emerald-600"
                                        />
                                    </div>
                                    <span className="text-[10px] font-medium text-slate-500">
                                        {m.month}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Requests by Status */}
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by Workflow Status
                        </h2>
                        <p className="mb-4 text-xs text-slate-500">
                            Distribution across active and finalized states
                        </p>

                        {charts.byStatus.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-500">
                                No request records found in your scope.
                            </p>
                        ) : (
                            <div className="space-y-2.5">
                                {charts.byStatus.map((row) => (
                                    <div key={row.status} className="space-y-1">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {formatStatusLabel(row.status)}
                                            </span>
                                            <span className="font-semibold text-slate-800 dark:text-slate-100">
                                                {row.count}
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            <div
                                                className={`h-full rounded-full ${STATUS_BAR_COLORS[row.status] ?? 'bg-slate-500'}`}
                                                style={{
                                                    width: `${Math.round((row.count / maxStatusCount) * 100)}%`,
                                                }}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Requests by Service Category */}
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by ICT Service Category
                        </h2>
                        <p className="mb-4 text-xs text-slate-500">
                            Breakdown based on selected FM-USTP-ICT-001 services
                        </p>

                        {charts.byCategory.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-500">
                                No service category selections recorded yet.
                            </p>
                        ) : (
                            <div className="space-y-2.5">
                                {charts.byCategory.map((cat) => (
                                    <div key={cat.name} className="space-y-1">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {cat.name}
                                            </span>
                                            <span className="font-semibold text-[#1a1851] dark:text-[#fcb315]">
                                                {cat.count}
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            <div
                                                className="h-full rounded-full bg-[#1a1851]"
                                                style={{
                                                    width: `${Math.round((cat.count / maxCategoryCount) * 100)}%`,
                                                }}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Requests by Department */}
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Requests by Department / Unit
                        </h2>
                        <p className="mb-4 text-xs text-slate-500">
                            Top requesting campus offices and units
                        </p>

                        {charts.byDepartment.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-500">
                                No departmental request records yet.
                            </p>
                        ) : (
                            <div className="space-y-2.5">
                                {charts.byDepartment.map((dept) => (
                                    <div key={dept.name} className="space-y-1">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-slate-700 dark:text-slate-300">
                                                {dept.name}
                                            </span>
                                            <span className="font-semibold text-slate-800 dark:text-slate-100">
                                                {dept.count}
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            <div
                                                className="h-full rounded-full bg-[#fcb315]"
                                                style={{
                                                    width: `${Math.round((dept.count / maxDeptCount) * 100)}%`,
                                                }}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                {/* Technician Workload */}
                {charts.technicianWorkload.length > 0 && (
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="mb-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                            Technician Workload & Completed Output
                        </h2>
                        <p className="mb-4 text-xs text-slate-500">
                            Active assigned tasks vs completed requests
                        </p>

                        <div className="grid gap-3 md:grid-cols-2">
                            {charts.technicianWorkload.map((tech) => (
                                <div
                                    key={tech.id}
                                    className="rounded-lg border border-slate-100 p-3 dark:border-slate-800"
                                >
                                    <div className="flex items-center justify-between text-xs">
                                        <div>
                                            <span className="font-semibold text-slate-800 dark:text-slate-100">
                                                {tech.name}
                                            </span>
                                            {tech.expertise && (
                                                <span className="ml-2 text-[11px] text-slate-500">
                                                    ({tech.expertise})
                                                </span>
                                            )}
                                        </div>
                                        <span className="text-slate-600 dark:text-slate-300">
                                            {tech.active} active /{' '}
                                            {tech.completed} completed
                                        </span>
                                    </div>
                                    <div className="mt-2 flex h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                        <div
                                            className="bg-[#fcb315]"
                                            style={{
                                                width: `${Math.round((tech.active / maxWorkloadCount) * 100)}%`,
                                            }}
                                        />
                                        <div
                                            className="bg-[#1a1851]"
                                            style={{
                                                width: `${Math.round((tech.completed / maxWorkloadCount) * 100)}%`,
                                            }}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
