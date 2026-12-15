import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Calendar,
    CheckCircle2,
    ClipboardList,
    Clock,
    FilePlus2,
    Inbox,
    LayoutDashboard,
    Package,
    Settings,
    ShieldCheck,
    TrendingUp,
    Wrench,
} from 'lucide-react';
import type { ElementType } from 'react';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';

type Period = 'month' | 'year';

type RecentJobRequest = {
    id: number;
    form_number: string;
    requester_name: string;
    priority: string | null;
    status: string;
    description: string;
    date: string | null;
};

type AssignedJobRequest = {
    id: number;
    form_number: string;
    requester_name: string;
    department_name: string | null;
    priority_level: string | null;
    status: string;
    problem_description: string;
    is_overdue: boolean;
    due_at: string | null;
};

type RecentIncident = {
    id: number;
    reporter_name: string;
    type: string;
    status: string;
    date: string | null;
};

type RecentBooking = {
    id: number;
    user_name: string;
    facility: string;
    status: string;
    date: string | null;
};

type IctSupportOverview = {
    total: number;
    periodTotal: number;
    incoming?: number;
    needsInfo?: number;
    awaitingAssignment?: number;
    inProgress?: number;
    repairApprovals?: number;
    overdue?: number;
    active?: number;
    toVerify?: number;
    resolved?: number;
};

type AssignedTasksOverview = {
    total: number;
    active: number;
    pendingStart: number;
    inProgress: number;
    completed: number;
    overdue: number;
};

type Overview = {
    ictSupport?: IctSupportOverview;
    assignedTasks?: AssignedTasksOverview;
    inventory?: { total: number; defective: number };
    bookings?: { total: number; pending: number; approved?: number };
    incidents?: { total: number; unresolved: number };
    pendingActions: { total: number };
};

type PendingActions = {
    ictIncoming?: number;
    ictAssignment?: number;
    ictRepairApprovals?: number;
    assignedTechTasks?: number;
    assignedOverdue?: number;
    ictToVerify?: number;
    ictNeedsInfo?: number;
    bookingApprovals?: number;
    incidentsUnresolved?: number;
};

type InventoryAlerts = {
    expiringSoon: number;
    expired: number;
    defective: number;
    underRepair: number;
};

type ActivitySeries = {
    labels: string[];
    bookings?: number[];
    jobRequests?: number[];
    incidents?: number[];
};

type Props = {
    isAdmin: boolean;
    isTechnician?: boolean;
    campusName?: string | null;
    period: Period | null;
    overview: Overview | null;
    pendingActions: PendingActions | null;
    assignedJobRequests?: AssignedJobRequest[];
    inventoryAlerts: InventoryAlerts | null;
    activitySeries: ActivitySeries | null;
    recentJobRequests?: RecentJobRequest[];
    recentIncidents: RecentIncident[];
    recentBookings: RecentBooking[];
};

type SeriesKey = 'bookings' | 'jobRequests' | 'incidents';

const SERIES_META: readonly { key: SeriesKey; label: string; color: string }[] =
    [
        { key: 'bookings', label: 'Bookings', color: '#10b981' },
        { key: 'jobRequests', label: 'ICT Requests', color: '#1a1851' },
        { key: 'incidents', label: 'Incidents', color: '#f43f5e' },
    ];

function overviewGridClass(count: number): string {
    if (count === 1) {
        return 'grid-cols-1 sm:max-w-md';
    }

    if (count === 2) {
        return 'grid-cols-1 sm:grid-cols-2';
    }

    if (count === 3) {
        return 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3';
    }

    if (count === 4) {
        return 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-4';
    }

    return 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3';
}

function quickActionGridClass(count: number): string {
    if (count === 2) {
        return 'grid-cols-1 sm:grid-cols-2';
    }

    if (count === 3) {
        return 'grid-cols-1 sm:grid-cols-3';
    }

    return 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-4';
}

function LineChart({ data }: { data: ActivitySeries }) {
    const width = 780;
    const height = 250;
    const padTop = 14;
    const padRight = 14;
    const padBottom = 26;
    const padLeft = 38;

    const series = SERIES_META.map((meta) => ({
        ...meta,
        values: data[meta.key] ?? [],
    })).filter((entry) => entry.values.length > 0);

    const max = Math.max(1, ...series.flatMap((entry) => entry.values));
    const step = Math.max(1, Math.ceil(max / 4));
    const yMax = step * 4;

    const count = data.labels.length;
    const xFor = (index: number) =>
        count <= 1
            ? padLeft
            : padLeft + (index * (width - padLeft - padRight)) / (count - 1);
    const yFor = (value: number) =>
        height - padBottom - (value / yMax) * (height - padTop - padBottom);

    const ticks = [0, step, step * 2, step * 3, step * 4];

    return (
        <div>
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="h-auto w-full"
                role="img"
                aria-label="Monthly system activity line chart"
            >
                {ticks.map((tick) => (
                    <g key={tick}>
                        <line
                            x1={padLeft}
                            x2={width - padRight}
                            y1={yFor(tick)}
                            y2={yFor(tick)}
                            stroke="rgba(15,23,42,0.08)"
                            strokeDasharray={tick === 0 ? undefined : '4 4'}
                        />
                        <text
                            x={padLeft - 8}
                            y={yFor(tick)}
                            textAnchor="end"
                            dominantBaseline="middle"
                            className="fill-slate-400 text-[10px]"
                        >
                            {tick}
                        </text>
                    </g>
                ))}
                {data.labels.map((label, index) => (
                    <text
                        key={`${label}-${index}`}
                        x={xFor(index)}
                        y={height - 8}
                        textAnchor="middle"
                        className="fill-slate-400 text-[10px]"
                    >
                        {label}
                    </text>
                ))}
                {series.map((entry) => (
                    <g key={entry.label}>
                        <polyline
                            fill="none"
                            stroke={entry.color}
                            strokeWidth={2.5}
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            points={entry.values
                                .map(
                                    (value, index) =>
                                        `${xFor(index)},${yFor(value)}`,
                                )
                                .join(' ')}
                        />
                        {entry.values.map((value, index) => (
                            <circle
                                key={`${entry.label}-${index}`}
                                cx={xFor(index)}
                                cy={yFor(value)}
                                r={3}
                                fill="#ffffff"
                                stroke={entry.color}
                                strokeWidth={2}
                            />
                        ))}
                    </g>
                ))}
            </svg>
            <div className="mt-3 flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                {series.map((entry) => (
                    <span
                        key={entry.label}
                        className="flex items-center gap-1.5 text-xs text-slate-500"
                    >
                        <span
                            className="size-2.5 rounded-full"
                            style={{ backgroundColor: entry.color }}
                        />
                        {entry.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

function ActivityFeed({
    recentJobRequests,
    recentIncidents,
    recentBookings,
}: {
    recentJobRequests: RecentJobRequest[];
    recentIncidents: RecentIncident[];
    recentBookings: RecentBooking[];
}) {
    type ActivityItem = {
        id: string;
        icon: ElementType;
        iconBg: string;
        iconText: string;
        title: string;
        subtitle: string;
        date: string | null;
        href: string;
    };

    const items: ActivityItem[] = [];

    recentJobRequests.forEach((req) => {
        items.push({
            id: `jr-${req.id}`,
            icon: ClipboardList,
            iconBg: 'bg-[#1a1851]/10',
            iconText: 'text-[#1a1851]',
            title: `${req.form_number} · ${req.requester_name}`,
            subtitle: `${req.status.replace(/_/g, ' ')}${req.priority ? ` · ${req.priority} priority` : ''}`,
            date: req.date,
            href: `/ict-support/requests/${req.id}`,
        });
    });

    recentIncidents.forEach((i) => {
        items.push({
            id: `inc-${i.id}`,
            icon: AlertTriangle,
            iconBg: 'bg-red-400/10',
            iconText: 'text-red-500',
            title: `Laboratory Incident by ${i.reporter_name}`,
            subtitle: `${i.type} · ${i.status.replace('_', ' ')}`,
            date: i.date,
            href: `/incidents/${i.id}`,
        });
    });

    recentBookings.forEach((b) => {
        items.push({
            id: `bk-${b.id}`,
            icon: Calendar,
            iconBg: 'bg-emerald-400/10',
            iconText: 'text-emerald-600',
            title: `Booking by ${b.user_name}`,
            subtitle: `${b.facility} · ${b.status}`,
            date: b.date,
            href: `/bookings/${b.id}`,
        });
    });

    items.sort((a, b) => {
        if (!a.date) {
            return 1;
        }

        if (!b.date) {
            return -1;
        }

        return new Date(b.date).getTime() - new Date(a.date).getTime();
    });

    const visible = items.slice(0, 8);

    return (
        <div className="space-y-0">
            {visible.map((item, idx) => {
                const Icon = item.icon;

                return (
                    <Link
                        key={item.id}
                        href={item.href}
                        className="group -mx-2 flex gap-3 rounded-lg px-2 py-3 transition-colors hover:bg-slate-50"
                    >
                        <div className="relative flex flex-col items-center">
                            <div
                                className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${item.iconBg}`}
                            >
                                <Icon className={`size-4 ${item.iconText}`} />
                            </div>
                            {idx < visible.length - 1 && (
                                <div className="mt-1 w-px flex-1 bg-slate-200" />
                            )}
                        </div>
                        <div className="min-w-0 flex-1 pb-1">
                            <p className="truncate text-sm font-medium text-slate-700 transition-colors group-hover:text-[#1a1851]">
                                {item.title}
                            </p>
                            <p className="mt-0.5 text-xs text-slate-400 capitalize">
                                {item.subtitle}
                            </p>
                        </div>
                        <span className="shrink-0 pt-0.5 text-[11px] text-slate-400">
                            {item.date ? formatRelativeTime(item.date) : ''}
                        </span>
                    </Link>
                );
            })}
            {visible.length === 0 && (
                <p className="py-8 text-center text-sm text-slate-400">
                    No recent activity
                </p>
            )}
        </div>
    );
}

function formatRelativeTime(dateStr: string): string {
    const date = new Date(dateStr);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffSec = Math.floor(diffMs / 1000);
    const diffMin = Math.floor(diffSec / 60);
    const diffHr = Math.floor(diffMin / 60);
    const diffDay = Math.floor(diffHr / 24);

    if (diffMin < 1) {
        return 'just now';
    }

    if (diffMin < 60) {
        return `${diffMin}m ago`;
    }

    if (diffHr < 24) {
        return `${diffHr}h ago`;
    }

    if (diffDay < 7) {
        return `${diffDay}d ago`;
    }

    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

type OverviewCard = {
    label: string;
    value: number;
    sub: string;
    icon: ElementType;
    href: string;
    highlight?: 'warning' | 'danger' | null;
    iconBg?: string;
    iconColor?: string;
};

export default function Dashboard({
    isAdmin,
    isTechnician = false,
    campusName,
    period,
    overview,
    pendingActions,
    assignedJobRequests = [],
    inventoryAlerts,
    activitySeries,
    recentJobRequests = [],
    recentIncidents,
    recentBookings,
}: Props) {
    const { auth } = usePage().props as {
        auth?: {
            user?: {
                name?: string;
                position?: string | null;
                department?: string | null;
                role?: { role_name?: string };
            };
        };
    };
    const user = auth?.user;
    const userName = user?.name?.split(' ')[0] ?? 'User';
    const position = user?.position ?? '';
    const department = user?.department ?? '';
    const isStudentUser = user?.role?.role_name === 'student';

    const today = new Date().toLocaleDateString('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });

    const hour = new Date().getHours();
    const greeting =
        hour < 12
            ? 'Good morning'
            : hour < 17
              ? 'Good afternoon'
              : 'Good evening';

    const activePeriod: Period = period ?? 'month';

    const actionTone = (label: string) => {
        if (/overdue|unresolved|rejected|needing info/i.test(label)) {
            return { text: 'text-rose-600', bar: 'bg-rose-500' };
        }

        if (/approval|awaiting|verify|incoming|assignment/i.test(label)) {
            return { text: 'text-amber-600', bar: 'bg-amber-400' };
        }

        return { text: 'text-slate-700', bar: 'bg-ustp-navy' };
    };

    const roleBadgeLabel = isAdmin
        ? 'ICT Administrator'
        : isTechnician
          ? 'Designated Technical Staff'
          : isStudentUser
            ? 'Student Portal'
            : 'Faculty & Staff';

    const firstAdminActionHref =
        (pendingActions?.ictIncoming ?? 0) > 0
            ? '/ict-support/incoming'
            : (pendingActions?.ictAssignment ?? 0) > 0
              ? '/ict-support/staff-assignment'
              : (pendingActions?.ictRepairApprovals ?? 0) > 0
                ? '/ict-support/repair-approvals'
                : (pendingActions?.bookingApprovals ?? 0) > 0
                  ? '/bookings?status=pending'
                  : (pendingActions?.incidentsUnresolved ?? 0) > 0
                    ? '/incidents'
                    : '/ict-support/dashboard';

    const quickActions = isAdmin
        ? [
              {
                  label: 'ICT Support Dashboard',
                  href: '/ict-support/dashboard',
                  icon: LayoutDashboard,
                  color: 'bg-ustp-gold text-ustp-navy hover:bg-ustp-gold/90',
              },
              {
                  label: 'Incoming Requests',
                  href: '/ict-support/incoming',
                  icon: Inbox,
                  color: 'bg-white border border-slate-200 text-slate-700 hover:border-ustp-navy/30 hover:bg-slate-50',
              },
              {
                  label: 'Reservations & Approvals',
                  href: '/bookings?status=pending',
                  icon: Calendar,
                  color: 'bg-white border border-slate-200 text-slate-700 hover:border-ustp-navy/30 hover:bg-slate-50',
              },
              {
                  label: 'System & ICT Settings',
                  href: '/admin/settings',
                  icon: Settings,
                  color: 'bg-white border border-slate-200 text-slate-700 hover:border-ustp-navy/30 hover:bg-slate-50',
              },
          ]
        : isTechnician
          ? [
                {
                    label: 'Technical Services',
                    href: '/ict-support/technical-services',
                    icon: Wrench,
                    color: 'bg-ustp-navy text-white hover:bg-ustp-navy/90',
                },
                {
                    label: 'Submit Job Request',
                    href: '/ict-support/requests/create',
                    icon: FilePlus2,
                    color: 'bg-ustp-gold text-ustp-navy hover:bg-ustp-gold/90',
                },
                {
                    label: 'Book a Facility',
                    href: '/bookings/create',
                    icon: Calendar,
                    color: 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50',
                },
                {
                    label: 'View My Bookings',
                    href: '/bookings',
                    icon: Calendar,
                    color: 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50',
                },
            ]
          : isStudentUser
            ? [
                  {
                      label: 'Request E-mail / M365 Support',
                      href: '/ict-support/requests/create',
                      icon: FilePlus2,
                      color: 'bg-ustp-navy text-white hover:bg-ustp-navy/90',
                  },
                  {
                      label: 'View My Job Requests',
                      href: '/ict-support/requests',
                      icon: ClipboardList,
                      color: 'bg-ustp-gold text-ustp-navy hover:bg-ustp-gold/90',
                  },
                  {
                      label: 'Verification & Feedback',
                      href: '/ict-support/verification-feedback',
                      icon: CheckCircle2,
                      color: 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50',
                  },
              ]
            : [
                  {
                      label: 'Submit Job Request',
                      href: '/ict-support/requests/create',
                      icon: FilePlus2,
                      color: 'bg-ustp-navy text-white hover:bg-ustp-navy/90',
                  },
                  {
                      label: 'My Job Requests',
                      href: '/ict-support/requests',
                      icon: ClipboardList,
                      color: 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50',
                  },
                  {
                      label: 'Book a Facility',
                      href: '/bookings/create',
                      icon: Calendar,
                      color: 'bg-ustp-gold text-ustp-navy hover:bg-ustp-gold/90',
                  },
                  {
                      label: 'View My Bookings',
                      href: '/bookings',
                      icon: Calendar,
                      color: 'bg-white border border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50',
                  },
              ];

    const adminCards: OverviewCard[] =
        overview &&
        overview.inventory &&
        overview.bookings &&
        overview.incidents
            ? [
                  {
                      label: 'ICT Job Requests',
                      value: overview.ictSupport?.total ?? 0,
                      sub: `${overview.ictSupport?.incoming ?? 0} incoming · ${overview.ictSupport?.inProgress ?? 0} active`,
                      icon: ClipboardList,
                      href: '/ict-support/requests',
                      iconBg: 'bg-[#1a1851]/8',
                      iconColor: 'text-[#1a1851]',
                  },
                  {
                      label: 'Repair Approvals',
                      value: overview.ictSupport?.repairApprovals ?? 0,
                      sub:
                          (overview.ictSupport?.overdue ?? 0) > 0
                              ? `${overview.ictSupport?.overdue} SLA overdue`
                              : 'DPM Note 4.3 queue',
                      icon: ShieldCheck,
                      href: '/ict-support/repair-approvals',
                      highlight:
                          (overview.ictSupport?.overdue ?? 0) > 0
                              ? 'danger'
                              : (overview.ictSupport?.repairApprovals ?? 0) > 0
                                ? 'warning'
                                : null,
                      iconBg: 'bg-amber-50',
                      iconColor: 'text-amber-700',
                  },
                  {
                      label: 'ICT Inventory',
                      value: overview.inventory.total,
                      sub: `${overview.inventory.defective} defective`,
                      icon: Package,
                      href: '/inventory',
                      iconBg: 'bg-sky-50',
                      iconColor: 'text-sky-700',
                  },
                  {
                      label: 'Facility Bookings',
                      value: overview.bookings.total,
                      sub: `${overview.bookings.pending} pending`,
                      icon: Calendar,
                      href: '/bookings',
                      iconBg: 'bg-emerald-50',
                      iconColor: 'text-emerald-700',
                  },
                  {
                      label: 'Lab Incidents',
                      value: overview.incidents.total,
                      sub: `${overview.incidents.unresolved} unresolved`,
                      icon: AlertTriangle,
                      href: '/incidents',
                      highlight:
                          overview.incidents.unresolved > 0 ? 'warning' : null,
                      iconBg: 'bg-rose-50',
                      iconColor: 'text-rose-600',
                  },
                  {
                      label: 'Pending Actions',
                      value: overview.pendingActions.total,
                      sub: 'Needs attention',
                      icon: Clock,
                      href: firstAdminActionHref,
                      highlight:
                          overview.pendingActions.total > 0 ? 'warning' : null,
                      iconBg: 'bg-amber-50',
                      iconColor: 'text-amber-600',
                  },
              ]
            : [];

    const technicianCards: OverviewCard[] = overview
        ? [
              {
                  label: 'Assigned Tech Tasks',
                  value: overview.assignedTasks?.active ?? 0,
                  sub: `${overview.assignedTasks?.overdue ?? 0} overdue · ${overview.assignedTasks?.completed ?? 0} completed`,
                  icon: Wrench,
                  href: '/ict-support/technical-services',
                  highlight:
                      (overview.assignedTasks?.overdue ?? 0) > 0
                          ? 'danger'
                          : (overview.assignedTasks?.active ?? 0) > 0
                            ? 'warning'
                            : null,
                  iconBg: 'bg-[#1a1851]/8',
                  iconColor: 'text-[#1a1851]',
              },
              {
                  label: 'My Job Requests',
                  value: overview.ictSupport?.total ?? 0,
                  sub: `${overview.ictSupport?.toVerify ?? 0} to verify · ${overview.ictSupport?.needsInfo ?? 0} needs info`,
                  icon: ClipboardList,
                  href: '/ict-support/requests',
                  iconBg: 'bg-sky-50',
                  iconColor: 'text-sky-700',
              },
              ...(overview.bookings
                  ? [
                        {
                            label: 'Facility Bookings',
                            value: overview.bookings.total,
                            sub: `${overview.bookings.pending} pending · ${overview.bookings.approved ?? 0} approved`,
                            icon: Calendar,
                            href: '/bookings',
                            iconBg: 'bg-emerald-50',
                            iconColor: 'text-emerald-700',
                        },
                    ]
                  : []),
              {
                  label: 'Pending Actions',
                  value: overview.pendingActions.total,
                  sub: 'Tasks & requests needing action',
                  icon: Clock,
                  href: '/ict-support/technical-services',
                  highlight:
                      overview.pendingActions.total > 0 ? 'warning' : null,
                  iconBg: 'bg-amber-50',
                  iconColor: 'text-amber-600',
              },
          ]
        : [];

    const requesterCards: OverviewCard[] = overview
        ? isStudentUser
            ? [
                  {
                      label: 'My Job Requests',
                      value: overview.ictSupport?.total ?? 0,
                      sub: `${overview.ictSupport?.active ?? 0} active`,
                      icon: ClipboardList,
                      href: '/ict-support/requests',
                      iconBg: 'bg-[#1a1851]/8',
                      iconColor: 'text-[#1a1851]',
                  },
                  {
                      label: 'Awaiting Verification',
                      value: overview.ictSupport?.toVerify ?? 0,
                      sub: `${overview.ictSupport?.needsInfo ?? 0} needing info`,
                      icon: CheckCircle2,
                      href: '/ict-support/verification-feedback',
                      highlight:
                          (overview.ictSupport?.toVerify ?? 0) > 0 ||
                          (overview.ictSupport?.needsInfo ?? 0) > 0
                              ? 'warning'
                              : null,
                      iconBg: 'bg-amber-50',
                      iconColor: 'text-amber-600',
                  },
                  {
                      label: 'Completed / Closed',
                      value: overview.ictSupport?.resolved ?? 0,
                      sub: 'Resolved E-mail & M365 requests',
                      icon: ShieldCheck,
                      href: '/ict-support/requests',
                      iconBg: 'bg-emerald-50',
                      iconColor: 'text-emerald-700',
                  },
              ]
            : [
                  {
                      label: 'My Job Requests',
                      value: overview.ictSupport?.total ?? 0,
                      sub: `${overview.ictSupport?.active ?? 0} active · ${overview.ictSupport?.resolved ?? 0} resolved`,
                      icon: ClipboardList,
                      href: '/ict-support/requests',
                      iconBg: 'bg-[#1a1851]/8',
                      iconColor: 'text-[#1a1851]',
                  },
                  {
                      label: 'Verify & Feedback',
                      value: overview.ictSupport?.toVerify ?? 0,
                      sub: `${overview.ictSupport?.needsInfo ?? 0} needing info`,
                      icon: CheckCircle2,
                      href: '/ict-support/verification-feedback',
                      highlight:
                          (overview.ictSupport?.toVerify ?? 0) > 0 ||
                          (overview.ictSupport?.needsInfo ?? 0) > 0
                              ? 'warning'
                              : null,
                      iconBg: 'bg-amber-50',
                      iconColor: 'text-amber-600',
                  },
                  ...(overview.bookings
                      ? [
                            {
                                label: 'Facility Bookings',
                                value: overview.bookings.total,
                                sub: `${overview.bookings.pending} pending`,
                                icon: Calendar,
                                href: '/bookings',
                                iconBg: 'bg-emerald-50',
                                iconColor: 'text-emerald-700',
                            },
                            ...(overview.bookings.approved !== undefined
                                ? [
                                      {
                                          label: 'Approved Bookings',
                                          value: overview.bookings.approved,
                                          sub: 'Ready for schedule',
                                          icon: Calendar,
                                          href: '/bookings',
                                          iconBg: 'bg-sky-50',
                                          iconColor: 'text-sky-700',
                                      },
                                  ]
                                : []),
                        ]
                      : []),
              ]
        : [];

    const cards = isAdmin
        ? adminCards
        : isTechnician
          ? technicianCards
          : requesterCards;

    const actionRows = !pendingActions
        ? []
        : isAdmin
          ? [
                {
                    label: 'Incoming ICT requests',
                    value: pendingActions.ictIncoming ?? 0,
                    href: '/ict-support/incoming',
                },
                {
                    label: 'Requests awaiting assignment',
                    value: pendingActions.ictAssignment ?? 0,
                    href: '/ict-support/staff-assignment',
                },
                {
                    label: 'Pending repair approvals',
                    value: pendingActions.ictRepairApprovals ?? 0,
                    href: '/ict-support/repair-approvals',
                },
                {
                    label: 'Booking approvals',
                    value: pendingActions.bookingApprovals ?? 0,
                    href: '/bookings?status=pending',
                },
                {
                    label: 'Unresolved incidents',
                    value: pendingActions.incidentsUnresolved ?? 0,
                    href: '/incidents',
                },
            ]
          : isTechnician
            ? [
                  {
                      label: 'Overdue assigned SLA tasks',
                      value: pendingActions.assignedOverdue ?? 0,
                      href: '/ict-support/technical-services',
                  },
                  {
                      label: 'Assigned technical tasks',
                      value: pendingActions.assignedTechTasks ?? 0,
                      href: '/ict-support/technical-services',
                  },
                  {
                      label: 'Services awaiting verification',
                      value: pendingActions.ictToVerify ?? 0,
                      href: '/ict-support/verification-feedback',
                  },
                  {
                      label: 'Requests needing info',
                      value: pendingActions.ictNeedsInfo ?? 0,
                      href: '/ict-support/requests',
                  },
                  ...(pendingActions.bookingApprovals !== undefined
                      ? [
                            {
                                label: 'Bookings awaiting approval',
                                value: pendingActions.bookingApprovals,
                                href: '/bookings',
                            },
                        ]
                      : []),
              ]
            : isStudentUser
              ? [
                    {
                        label: 'Services awaiting verification',
                        value: pendingActions.ictToVerify ?? 0,
                        href: '/ict-support/verification-feedback',
                    },
                    {
                        label: 'Requests needing info',
                        value: pendingActions.ictNeedsInfo ?? 0,
                        href: '/ict-support/requests',
                    },
                ]
              : [
                    {
                        label: 'Services awaiting verification',
                        value: pendingActions.ictToVerify ?? 0,
                        href: '/ict-support/verification-feedback',
                    },
                    {
                        label: 'Requests needing info',
                        value: pendingActions.ictNeedsInfo ?? 0,
                        href: '/ict-support/requests',
                    },
                    ...(pendingActions.bookingApprovals !== undefined
                        ? [
                              {
                                  label: 'Bookings awaiting approval',
                                  value: pendingActions.bookingApprovals,
                                  href: '/bookings',
                              },
                          ]
                        : []),
                ];
    const maxActionValue = Math.max(1, ...actionRows.map((row) => row.value));

    const alertRows = inventoryAlerts
        ? [
              {
                  label: 'Expiring Soon',
                  sub: 'Within the next 30 days',
                  value: inventoryAlerts.expiringSoon,
                  href: '/inventory/expirations',
                  icon: Clock,
              },
              {
                  label: 'Expired',
                  sub: 'Past expiration date',
                  value: inventoryAlerts.expired,
                  href: '/inventory/expirations',
                  icon: AlertTriangle,
              },
              {
                  label: 'Defective Equipment',
                  sub: 'Requires inspection',
                  value: inventoryAlerts.defective,
                  href: '/inventory/defective',
                  icon: Wrench,
              },
              {
                  label: 'Under Repair',
                  sub: 'Currently being serviced',
                  value: inventoryAlerts.underRepair,
                  href: '/inventory/under-repair',
                  icon: Package,
              },
          ]
        : [];

    const hasRequesterAction =
        !isAdmin &&
        ((overview?.ictSupport?.toVerify ?? 0) > 0 ||
            (overview?.ictSupport?.needsInfo ?? 0) > 0);

    return (
        <>
            <Head title="Dashboard" />
            <div className="min-h-full flex-1 bg-slate-50 text-slate-800">
                <div className="relative flex flex-1 flex-col gap-6 overflow-hidden p-4 md:p-6 lg:p-8">
                    <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-ustp-navy via-ustp-navy to-ustp-navy-light px-5 py-5 shadow-md sm:px-6 sm:py-6">
                        <div className="pointer-events-none absolute -top-16 -right-10 size-40 rounded-full bg-ustp-gold/10 blur-2xl" />
                        <div className="absolute inset-x-0 bottom-0 h-0.5 bg-ustp-gold" />

                        <div className="relative flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                            <div>
                                <div className="mb-1.5 flex flex-wrap items-center gap-2 text-xs text-white/70">
                                    <span className="inline-flex items-center rounded-full bg-ustp-gold/20 px-2.5 py-0.5 text-[10px] font-semibold tracking-wide text-ustp-gold uppercase">
                                        {roleBadgeLabel}
                                    </span>
                                    {campusName && (
                                        <span className="inline-flex items-center rounded-full bg-white/10 px-2.5 py-0.5 text-[10px] font-medium text-white/85">
                                            {campusName} Campus
                                        </span>
                                    )}
                                    {position && <span>{position}</span>}
                                    {department && <span>{department}</span>}
                                </div>
                                <h2 className="text-xl font-semibold tracking-tight text-white sm:text-2xl">
                                    {greeting},{' '}
                                    <span className="text-ustp-gold">
                                        {userName}
                                    </span>
                                </h2>
                                <p className="mt-1 text-xs text-white/55">
                                    {today}
                                </p>
                                {overview &&
                                    overview.pendingActions.total > 0 && (
                                        <p className="mt-2 inline-flex items-center gap-1.5 rounded-full border border-ustp-gold/30 bg-ustp-gold/15 px-2.5 py-0.5 text-[11px] font-semibold text-ustp-gold">
                                            <span className="size-1.5 rounded-full bg-ustp-gold" />
                                            {overview.pendingActions.total} item
                                            {overview.pendingActions.total !== 1
                                                ? 's'
                                                : ''}{' '}
                                            need attention
                                        </p>
                                    )}
                            </div>

                            <div className="flex items-center gap-0.5 self-start rounded-lg border border-white/15 bg-white/10 p-0.5 sm:self-auto">
                                {(['month', 'year'] as const).map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        onClick={() =>
                                            router.get(
                                                '/dashboard',
                                                { period: value },
                                                {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                },
                                            )
                                        }
                                        className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                            activePeriod === value
                                                ? 'bg-ustp-gold text-ustp-navy'
                                                : 'text-white/65 hover:text-white'
                                        }`}
                                    >
                                        {value === 'month'
                                            ? 'Monthly'
                                            : 'Yearly'}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Quick Actions */}
                    {quickActions.length > 0 && (
                        <div>
                            <h2 className="mb-3 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                                Quick Actions
                            </h2>
                            <div
                                className={`grid gap-3 ${quickActionGridClass(quickActions.length)}`}
                            >
                                {quickActions.map((action) => (
                                    <Link
                                        key={action.label}
                                        href={action.href}
                                        className={`flex items-center gap-2.5 rounded-xl px-4 py-3 text-sm font-semibold shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md ${action.color}`}
                                    >
                                        <action.icon className="size-4 shrink-0" />
                                        <span className="leading-tight">
                                            {action.label}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Role Guidance & Action Callout */}
                    {(hasRequesterAction || isStudentUser) && (
                        <div className="flex flex-col gap-3 rounded-2xl border border-ustp-navy/15 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div>
                                <p className="text-xs font-semibold text-ustp-navy">
                                    {isStudentUser
                                        ? 'Student ICT Technical Support Scope'
                                        : 'Action Required on Your ICT Job Requests'}
                                </p>
                                <p className="mt-1 text-xs leading-5 text-slate-500">
                                    {isStudentUser
                                        ? 'Submit Job Requests for E-mail and Microsoft 365 assistance, track technician updates, and confirm completion once resolved.'
                                        : 'You have completed ICT services waiting for your verification or requests awaiting additional details.'}
                                </p>
                            </div>
                            {hasRequesterAction && (
                                <Link
                                    href={
                                        (overview?.ictSupport?.toVerify ?? 0) > 0
                                            ? '/ict-support/verification-feedback'
                                            : '/ict-support/requests'
                                    }
                                    className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-ustp-gold px-3.5 py-2 text-xs font-semibold text-ustp-navy shadow-sm transition-colors hover:bg-ustp-gold/90"
                                >
                                    <span>
                                        {(overview?.ictSupport?.toVerify ?? 0) >
                                        0
                                            ? 'Verify Completed Service'
                                            : 'Provide Request Details'}
                                    </span>
                                    <ArrowRight className="size-3.5" />
                                </Link>
                            )}
                        </div>
                    )}

                    {/* Overview Cards */}
                    {cards.length > 0 && (
                        <div>
                            <h2 className="mb-3 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                                Overview
                            </h2>
                            <div
                                className={`grid gap-4 ${overviewGridClass(cards.length)}`}
                            >
                                {cards.map((card) => {
                                    const borderTone =
                                        card.highlight === 'danger'
                                            ? 'border-rose-300 ring-1 ring-rose-200'
                                            : card.highlight === 'warning'
                                              ? 'border-amber-300 ring-1 ring-amber-200'
                                              : 'border-slate-200';
                                    const valueTone =
                                        card.highlight === 'danger'
                                            ? 'text-rose-600'
                                            : card.highlight === 'warning'
                                              ? 'text-amber-600'
                                              : 'text-slate-800';

                                    return (
                                        <Link
                                            key={card.label}
                                            href={card.href}
                                            className={`group relative flex flex-col justify-between overflow-hidden rounded-2xl border bg-white p-5 shadow-sm transition-all hover:-translate-y-0.5 hover:border-[#fcb315] hover:shadow-md ${borderTone}`}
                                        >
                                            <div className="absolute inset-x-0 top-0 h-0.5 bg-ustp-gold/85" />
                                            <div className="flex items-start justify-between gap-3">
                                                <p className="text-sm font-medium text-slate-600">
                                                    {card.label}
                                                </p>
                                                <div
                                                    className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${card.iconBg ?? 'bg-ustp-navy/5'}`}
                                                >
                                                    <card.icon
                                                        className={`size-4 ${card.iconColor ?? 'text-ustp-navy'}`}
                                                    />
                                                </div>
                                            </div>
                                            <p
                                                className={`mt-4 text-3xl font-bold tracking-tight sm:text-4xl ${valueTone}`}
                                            >
                                                {card.value}
                                            </p>
                                            <p className="mt-2 truncate text-xs text-slate-400 group-hover:text-slate-600">
                                                {card.sub}
                                            </p>
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* Designated Technician Queue */}
                    {isTechnician && (
                        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                                <div className="flex items-center gap-3">
                                    <div className="flex size-9 items-center justify-center rounded-lg bg-[#1a1851]/8">
                                        <Wrench className="size-4 text-[#1a1851]" />
                                    </div>
                                    <div>
                                        <h3 className="text-sm font-semibold text-slate-800">
                                            Assigned Technical Tasks
                                        </h3>
                                        <p className="text-[11px] text-slate-400">
                                            Prioritized queue assigned to you
                                        </p>
                                    </div>
                                </div>
                                <Link
                                    href="/ict-support/technical-services"
                                    className="text-xs font-semibold text-[#1a1851] hover:underline"
                                >
                                    Open Services Queue
                                </Link>
                            </div>
                            {assignedJobRequests.length === 0 ? (
                                <p className="px-5 py-6 text-center text-xs text-slate-500">
                                    No active assigned technical tasks right
                                    now.
                                </p>
                            ) : (
                                <div className="divide-y divide-slate-100">
                                    {assignedJobRequests.map((task) => (
                                        <Link
                                            key={task.id}
                                            href={`/ict-support/technical-services/${task.id}`}
                                            className="flex flex-col gap-2 px-5 py-3.5 transition-colors hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-xs font-bold text-[#1a1851]">
                                                        {task.form_number}
                                                    </span>
                                                    <PriorityBadge
                                                        priority={
                                                            task.priority_level
                                                        }
                                                    />
                                                    <WorkflowStatusBadge
                                                        status={task.status}
                                                    />
                                                    {task.is_overdue && (
                                                        <span className="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold text-rose-700">
                                                            SLA Overdue
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="mt-1 truncate text-xs text-slate-600">
                                                    {task.problem_description}
                                                </p>
                                                <p className="mt-0.5 text-[11px] text-slate-400">
                                                    {task.requester_name}
                                                    {task.department_name
                                                        ? ` · ${task.department_name}`
                                                        : ''}
                                                </p>
                                            </div>
                                            <span className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-[#1a1851]">
                                                Workspace
                                                <ArrowRight className="size-3.5" />
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    {/* Activity Chart + Pending Actions */}
                    {actionRows.length > 0 && (
                        <div
                            className={
                                activitySeries
                                    ? 'grid gap-5 lg:grid-cols-3'
                                    : ''
                            }
                        >
                            {activitySeries && (
                                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
                                    <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-9 items-center justify-center rounded-lg bg-ustp-light-blue/10">
                                                <TrendingUp className="size-4 text-ustp-light-blue" />
                                            </div>
                                            <div>
                                                <h3 className="text-sm font-semibold text-slate-800">
                                                    {activePeriod === 'month'
                                                        ? '30-Day System Activity'
                                                        : 'Annual System Activity'}
                                                </h3>
                                                <p className="text-[11px] text-slate-400">
                                                    Activity by operational
                                                    module
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="p-5">
                                        <LineChart data={activitySeries} />
                                    </div>
                                </div>
                            )}

                            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                                <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                                    <div className="flex items-center gap-3">
                                        <div className="flex size-9 items-center justify-center rounded-lg bg-orange-50">
                                            <Clock className="size-4 text-orange-600" />
                                        </div>
                                        <div>
                                            <h3 className="text-sm font-semibold text-slate-800">
                                                Pending Actions
                                            </h3>
                                            <p className="text-[11px] text-slate-400">
                                                Queues that need attention
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div className="space-y-4 p-5">
                                    {actionRows.map((row) => {
                                        const tone = actionTone(row.label);
                                        const attention = row.value > 0;

                                        return (
                                            <Link
                                                key={row.label}
                                                href={row.href}
                                                className="group block"
                                            >
                                                <div className="mb-1.5 flex items-center justify-between gap-2">
                                                    <span
                                                        className={`text-xs font-medium transition-colors ${
                                                            attention
                                                                ? tone.text
                                                                : 'text-slate-400'
                                                        } group-hover:underline`}
                                                    >
                                                        {row.label}
                                                    </span>
                                                    <span
                                                        className={`text-xs font-bold ${
                                                            attention
                                                                ? tone.text
                                                                : 'text-slate-400'
                                                        }`}
                                                    >
                                                        {row.value}
                                                    </span>
                                                </div>
                                                <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                                                    <div
                                                        className={`h-full rounded-full transition-all duration-700 ${
                                                            attention
                                                                ? tone.bar
                                                                : 'bg-slate-300'
                                                        }`}
                                                        style={{
                                                            width: `${(row.value / maxActionValue) * 100}%`,
                                                        }}
                                                    />
                                                </div>
                                            </Link>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Admin: Inventory Alerts */}
                    {isAdmin && alertRows.length > 0 && (
                        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                                <div className="flex items-center gap-3">
                                    <div className="flex size-9 items-center justify-center rounded-lg bg-rose-50">
                                        <AlertTriangle className="size-4 text-rose-600" />
                                    </div>
                                    <div>
                                        <h3 className="text-sm font-semibold text-slate-800">
                                            Inventory Alerts
                                        </h3>
                                        <p className="text-[11px] text-slate-400">
                                            Items requiring action
                                        </p>
                                    </div>
                                </div>
                                <Link
                                    href="/inventory"
                                    className="group flex items-center gap-1 text-xs font-medium text-ustp-light-blue/70 transition-colors hover:text-ustp-light-blue"
                                >
                                    View all
                                </Link>
                            </div>
                            <div className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-4">
                                {alertRows.map((row) => (
                                    <Link
                                        key={row.label}
                                        href={row.href}
                                        className="group flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4 transition-all hover:border-slate-300 hover:bg-white hover:shadow-sm"
                                    >
                                        <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100">
                                            <row.icon className="size-4 text-slate-600" />
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-xs font-semibold text-slate-700 group-hover:text-slate-900">
                                                {row.label}
                                            </p>
                                            <p className="truncate text-[11px] text-slate-400">
                                                {row.sub}
                                            </p>
                                        </div>
                                        <span
                                            className={`ml-auto text-lg font-semibold ${
                                                row.value > 0
                                                    ? /expired|defective/i.test(
                                                          row.label,
                                                      )
                                                        ? 'text-rose-600'
                                                        : 'text-amber-600'
                                                    : 'text-slate-400'
                                            }`}
                                        >
                                            {row.value}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Recent Activity */}
                    <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                            <div className="flex items-center gap-3">
                                <div className="flex size-9 items-center justify-center rounded-lg bg-slate-100">
                                    <Clock className="size-4 text-slate-500" />
                                </div>
                                <div>
                                    <h3 className="text-sm font-semibold text-slate-800">
                                        Recent Activity
                                    </h3>
                                    <p className="text-[11px] text-slate-400">
                                        Across your active modules
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div className="p-5">
                            <ActivityFeed
                                recentJobRequests={recentJobRequests}
                                recentIncidents={recentIncidents}
                                recentBookings={recentBookings}
                            />
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = () => ({
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
    ],
});
