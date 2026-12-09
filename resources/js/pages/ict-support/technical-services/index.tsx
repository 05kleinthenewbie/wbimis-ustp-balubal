import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    Laptop,
    Search,
    Wrench,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
    IctServiceCategoryOption,
    PaginatedResponse,
    TechnicalServiceQueueItem,
} from '@/types';

type Props = {
    requests: PaginatedResponse<TechnicalServiceQueueItem>;
    stats: {
        pending_acceptance: number;
        in_progress: number;
        handed_off: number;
        repair_jobs: number;
    };
    categories: Pick<IctServiceCategoryOption, 'id' | 'name'>[];
    priorities: string[];
    statuses: string[];
    filters: {
        search: string;
        status: string;
        priority: string;
        category_id: string;
        date_from: string;
        date_to: string;
        scope: string;
    };
    can: {
        switchScope: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function TechnicalServicesIndex({
    requests,
    stats,
    categories,
    priorities,
    statuses,
    filters,
    can,
}: Props) {
    const { flash } = usePage<FlashProps>().props;

    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [categoryId, setCategoryId] = useState(filters.category_id);
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const [scope, setScope] = useState(filters.scope);

    function applyFilters(overrides?: Partial<typeof filters>) {
        const next = {
            search,
            status,
            priority,
            category_id: categoryId,
            date_from: dateFrom,
            date_to: dateTo,
            scope,
            ...overrides,
        };

        const params: Record<string, string> = {};

        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }

        if (next.status !== 'active') {
            params.status = next.status;
        }

        if (next.priority !== 'all') {
            params.priority = next.priority;
        }

        if (next.category_id !== 'all') {
            params.category_id = next.category_id;
        }

        if (next.date_from !== '') {
            params.date_from = next.date_from;
        }

        if (next.date_to !== '') {
            params.date_to = next.date_to;
        }

        if (can.switchScope && next.scope !== '') {
            params.scope = next.scope;
        }

        router.get('/ict-support/technical-services', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    function clearFilters() {
        setSearch('');
        setStatus('active');
        setPriority('all');
        setCategoryId('all');
        setDateFrom('');
        setDateTo('');
        applyFilters({
            search: '',
            status: 'active',
            priority: 'all',
            category_id: 'all',
            date_from: '',
            date_to: '',
        });
    }

    const hasActiveFilters =
        filters.search !== '' ||
        filters.status !== 'active' ||
        filters.priority !== 'all' ||
        filters.category_id !== 'all' ||
        filters.date_from !== '' ||
        filters.date_to !== '';

    return (
        <>
            <Head title="Technical Services" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title="Technical Services Workspace"
                        description="Accept assigned requests, log troubleshooting and repair records, sync inventory condition, and submit technical reports."
                        icon={Wrench}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="border-slate-200 bg-white text-xs"
                            >
                                <Link href="/ict-support/technical-reports">
                                    Technical Reports
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {[
                            {
                                label: 'Pending Acceptance',
                                value: stats.pending_acceptance,
                            },
                            { label: 'In Progress', value: stats.in_progress },
                            {
                                label: 'Completed / Handed Off',
                                value: stats.handed_off,
                            },
                            {
                                label: 'Repair Requests',
                                value: stats.repair_jobs,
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

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                    >
                        <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-6">
                            <div className="relative lg:col-span-2">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search request no., requestor, or location..."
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
                                <SelectTrigger className="border-slate-200 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="active">
                                        Active Assigned Queue
                                    </SelectItem>
                                    <SelectItem value="all">
                                        All Service Stages
                                    </SelectItem>
                                    {statuses.map((st) => (
                                        <SelectItem key={st} value={st}>
                                            {formatStatusLabel(st)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={priority}
                                onValueChange={(val) => {
                                    setPriority(val);
                                    applyFilters({ priority: val });
                                }}
                            >
                                <SelectTrigger className="border-slate-200 text-xs">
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
                                <SelectTrigger className="border-slate-200 text-xs">
                                    <SelectValue />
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

                            <div className="flex gap-2">
                                <Input
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                    aria-label="Assigned from date"
                                    className="border-slate-200 text-xs"
                                />
                                <Input
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                    aria-label="Assigned to date"
                                    className="border-slate-200 text-xs"
                                />
                            </div>
                        </div>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <div>
                                {can.switchScope && (
                                    <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs">
                                        {[
                                            {
                                                value: 'mine',
                                                label: 'Assigned to Me',
                                            },
                                            {
                                                value: 'all',
                                                label: 'All Technicians',
                                            },
                                        ].map((option) => (
                                            <button
                                                key={option.value}
                                                type="button"
                                                onClick={() => {
                                                    setScope(option.value);
                                                    applyFilters({
                                                        scope: option.value,
                                                    });
                                                }}
                                                className={`rounded-md px-3 py-1 font-medium transition-colors ${
                                                    scope === option.value
                                                        ? 'bg-ustp-navy text-white'
                                                        : 'text-slate-600 hover:text-ustp-navy'
                                                }`}
                                            >
                                                {option.label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>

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

                    {requests.data.length === 0 ? (
                        <div className="flex min-h-72 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <CheckCircle2 className="mb-3 size-10 text-emerald-600" />
                            <h2 className="text-sm font-semibold text-slate-800">
                                No technical service requests found
                            </h2>
                            <p className="mt-1.5 max-w-md text-xs text-slate-500">
                                {hasActiveFilters
                                    ? 'Try clearing or adjusting your active filters.'
                                    : 'Assigned job requests will appear here once dispatched by an ICT Coordinator.'}
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-slate-200 bg-slate-50">
                                        <tr>
                                            {[
                                                'Request No.',
                                                'Requestor & Issue',
                                                'Priority',
                                                'Status',
                                                'Assigned',
                                                'Workspace',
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
                                                className="hover:bg-slate-50/70"
                                            >
                                                <td className="px-4 py-3.5 align-top">
                                                    <Link
                                                        href={`/ict-support/technical-services/${item.id}`}
                                                        className="font-semibold text-ustp-navy hover:underline"
                                                    >
                                                        {item.form_number}
                                                    </Link>
                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                        {item.is_repair_request && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-amber-200 bg-amber-50 text-[10px] text-amber-800"
                                                            >
                                                                Repair
                                                            </Badge>
                                                        )}
                                                        {item.items_count >
                                                            0 && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-slate-200 bg-slate-50 text-[10px]"
                                                            >
                                                                <Laptop className="mr-1 size-3" />
                                                                {
                                                                    item.items_count
                                                                }
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </td>

                                                <td className="max-w-sm px-4 py-3.5 align-top">
                                                    <p className="text-xs font-semibold text-slate-800">
                                                        {item.requester?.name}{' '}
                                                        {item.department?.name
                                                            ? `(${item.department.name})`
                                                            : ''}
                                                    </p>
                                                    <p className="mt-1 line-clamp-2 text-xs text-slate-600">
                                                        {
                                                            item.problem_description
                                                        }
                                                    </p>
                                                    {item.is_resolution_overdue && (
                                                        <span className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-rose-600">
                                                            <AlertTriangle className="size-3" />
                                                            Resolution SLA overdue
                                                        </span>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <PriorityBadge
                                                        priority={
                                                            item.priority_level
                                                        }
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <WorkflowStatusBadge
                                                        status={item.status}
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs text-slate-600">
                                                    <p>
                                                        {formatDateShort(
                                                            item.assigned_at,
                                                        )}
                                                    </p>
                                                    {item.assigned_staff && (
                                                        <p className="text-[11px] text-slate-400">
                                                            {
                                                                item
                                                                    .assigned_staff
                                                                    .name
                                                            }
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        className="h-8 bg-ustp-gold px-3 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                                    >
                                                        <Link
                                                            href={`/ict-support/technical-services/${item.id}`}
                                                        >
                                                            Open Workspace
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
                                {requests.data.map((item) => (
                                    <div
                                        key={item.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <Link
                                                href={`/ict-support/technical-services/${item.id}`}
                                                className="text-sm font-semibold text-ustp-navy hover:underline"
                                            >
                                                {item.form_number}
                                            </Link>
                                            <WorkflowStatusBadge
                                                status={item.status}
                                            />
                                        </div>
                                        <p className="mt-1 text-xs text-slate-500">
                                            {item.requester?.name}
                                        </p>
                                        <p className="mt-2 line-clamp-2 text-xs text-slate-700">
                                            {item.problem_description}
                                        </p>
                                        <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                            <PriorityBadge
                                                priority={item.priority_level}
                                            />
                                            <Button
                                                asChild
                                                size="sm"
                                                className="h-8 bg-ustp-gold text-xs font-semibold text-ustp-navy"
                                            >
                                                <Link
                                                    href={`/ict-support/technical-services/${item.id}`}
                                                >
                                                    Workspace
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
        </>
    );
}
