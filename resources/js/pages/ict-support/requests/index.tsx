import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    ClipboardList,
    Plus,
    Search,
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
    JobRequestSummary,
    PaginatedResponse,
} from '@/types';

type Props = {
    requests: PaginatedResponse<JobRequestSummary>;
    stats: {
        total: number;
        open_queue: number;
        needs_info: number;
        active_service: number;
        resolved: number;
    };
    categories: Pick<IctServiceCategoryOption, 'id' | 'name' | 'slug'>[];
    statuses: string[];
    filters: {
        search: string;
        status: string;
        category_id: string;
        date_from: string;
        date_to: string;
        scope: string;
    };
    can: {
        create: boolean;
        switchScope: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function JobRequestsIndex({
    requests,
    stats,
    categories,
    statuses,
    filters,
    can,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [categoryId, setCategoryId] = useState(filters.category_id);
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const [scope, setScope] = useState(filters.scope);
    const [isFiltering, setIsFiltering] = useState(false);

    function applyFilters(overrides?: Partial<typeof filters>) {
        const next = {
            search,
            status,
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

        if (next.status !== 'all') {
            params.status = next.status;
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

        router.get('/ict-support/requests', params, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsFiltering(true),
            onFinish: () => setIsFiltering(false),
        });
    }

    function clearFilters() {
        setSearch('');
        setStatus('all');
        setCategoryId('all');
        setDateFrom('');
        setDateTo('');
        applyFilters({
            search: '',
            status: 'all',
            category_id: 'all',
            date_from: '',
            date_to: '',
        });
    }

    const hasActiveFilters =
        filters.search !== '' ||
        filters.status !== 'all' ||
        filters.category_id !== 'all' ||
        filters.date_from !== '' ||
        filters.date_to !== '';

    return (
        <>
            <Head title="Job Requests" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title={
                            can.switchScope && filters.scope === 'all'
                                ? 'ICT Job Requests'
                                : 'My Job Requests'
                        }
                        description="Track submitted FM-USTP-ICT-001 requests, status updates, and staff assignments."
                        icon={ClipboardList}
                        actions={
                            can.create && (
                                <Button
                                    asChild
                                    className="h-10 bg-ustp-gold px-4 text-xs font-semibold text-ustp-navy shadow-sm hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    <Link href="/ict-support/requests/create">
                                        <Plus className="mr-1.5 size-4" />
                                        New Job Request
                                    </Link>
                                </Button>
                            )
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {/* Stats Cards */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                        {[
                            { label: 'Total Requests', value: stats.total },
                            {
                                label: 'Pending / Evaluated',
                                value: stats.open_queue,
                            },
                            { label: 'Needs Info', value: stats.needs_info },
                            {
                                label: 'In Service',
                                value: stats.active_service,
                            },
                            {
                                label: 'Completed / Closed',
                                value: stats.resolved,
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

                    {/* Filters */}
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
                                    placeholder="Search form no., issue, or location..."
                                    aria-label="Search job requests"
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
                                <SelectTrigger
                                    aria-label="Filter by status"
                                    className="border-slate-200 text-xs"
                                >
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

                            <Select
                                value={categoryId}
                                onValueChange={(val) => {
                                    setCategoryId(val);
                                    applyFilters({ category_id: val });
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter by category"
                                    className="border-slate-200 text-xs"
                                >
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

                            <Input
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                                aria-label="Requested from date"
                                className="border-slate-200 text-xs"
                            />

                            <Input
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                                aria-label="Requested to date"
                                className="border-slate-200 text-xs"
                            />
                        </div>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <div className="flex flex-wrap items-center gap-2">
                                {can.switchScope && (
                                    <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs">
                                        {[
                                            {
                                                value: 'mine',
                                                label: 'My Requests',
                                            },
                                            {
                                                value: 'all',
                                                label: 'All Visible',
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
                                    disabled={isFiltering}
                                    className="h-8 bg-ustp-navy text-xs text-white hover:bg-ustp-navy-light"
                                >
                                    {isFiltering ? 'Filtering...' : 'Apply Filters'}
                                </Button>
                            </div>
                        </div>
                    </form>

                    {/* List / Empty State */}
                    {requests.data.length === 0 ? (
                        <div className="flex min-h-72 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <div className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-ustp-navy/5 text-ustp-navy">
                                <ClipboardList className="size-6" />
                            </div>
                            <h2 className="text-sm font-semibold text-slate-800">
                                {hasActiveFilters
                                    ? 'No matching job requests found'
                                    : 'No job requests yet'}
                            </h2>
                            <p className="mt-1.5 max-w-md text-xs leading-5 text-slate-500">
                                {hasActiveFilters
                                    ? 'Try clearing or adjusting your search query, status, category, or date filters.'
                                    : 'Submit a new ICT Job Request to report technical issues, hardware repairs, or software/account requests.'}
                            </p>
                            {can.create && !hasActiveFilters && (
                                <Button
                                    asChild
                                    className="mt-4 h-9 bg-ustp-gold px-4 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                >
                                    <Link href="/ict-support/requests/create">
                                        Submit First Job Request
                                    </Link>
                                </Button>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Desktop Table */}
                            <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-slate-200 bg-slate-50">
                                        <tr>
                                            {[
                                                'Request No.',
                                                'Services & Issue',
                                                'Submitted',
                                                'Priority',
                                                'Status',
                                                'Assigned Staff',
                                                'Action',
                                            ].map((header) => (
                                                <th
                                                    key={header}
                                                    className="px-4 py-3 text-left text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
                                                >
                                                    {header}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {requests.data.map((req) => (
                                            <tr
                                                key={req.id}
                                                className="transition-colors hover:bg-slate-50/70"
                                            >
                                                <td className="px-4 py-3.5 align-top">
                                                    <Link
                                                        href={`/ict-support/requests/${req.id}`}
                                                        className="font-semibold text-ustp-navy hover:underline"
                                                    >
                                                        {req.form_number}
                                                    </Link>
                                                    {req.requester && (
                                                        <p className="mt-0.5 text-[11px] text-slate-500">
                                                            {req.requester.name}
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="max-w-xs px-4 py-3.5 align-top">
                                                    <div className="flex flex-wrap gap-1">
                                                        {req.services.map(
                                                            (svc) => (
                                                                <Badge
                                                                    key={svc.id}
                                                                    variant="outline"
                                                                    className="border-slate-200 bg-slate-50 text-[10px] text-slate-600"
                                                                >
                                                                    {svc.service_type_name ??
                                                                        'Service'}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </div>
                                                    <p className="mt-1 line-clamp-2 text-xs text-slate-700">
                                                        {
                                                            req.problem_description
                                                        }
                                                    </p>
                                                    {req.is_response_overdue && (
                                                        <span className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-rose-600">
                                                            <AlertTriangle className="size-3" />
                                                            Response SLA overdue
                                                        </span>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs text-slate-600">
                                                    {formatDateShort(
                                                        req.requested_at,
                                                    )}
                                                    {req.department && (
                                                        <p className="mt-0.5 text-[11px] text-slate-400">
                                                            {
                                                                req.department
                                                                    .name
                                                            }
                                                        </p>
                                                    )}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <PriorityBadge
                                                        priority={
                                                            req.priority_level
                                                        }
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <WorkflowStatusBadge
                                                        status={req.status}
                                                    />
                                                </td>

                                                <td className="px-4 py-3.5 align-top text-xs text-slate-600">
                                                    {req.assigned_staff
                                                        ? req.assigned_staff
                                                              .name
                                                        : 'Unassigned'}
                                                </td>

                                                <td className="px-4 py-3.5 align-top">
                                                    <Button
                                                        asChild
                                                        variant="outline"
                                                        size="sm"
                                                        className="h-8 border-slate-200 text-xs"
                                                    >
                                                        <Link
                                                            href={`/ict-support/requests/${req.id}`}
                                                        >
                                                            Details
                                                            <ArrowUpRight className="ml-1 size-3.5" />
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile Cards */}
                            <div className="space-y-3 md:hidden">
                                {requests.data.map((req) => (
                                    <div
                                        key={req.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <Link
                                                    href={`/ict-support/requests/${req.id}`}
                                                    className="text-sm font-semibold text-ustp-navy hover:underline"
                                                >
                                                    {req.form_number}
                                                </Link>
                                                <p className="text-[11px] text-slate-500">
                                                    {formatDateShort(
                                                        req.requested_at,
                                                    )}
                                                </p>
                                            </div>
                                            <WorkflowStatusBadge
                                                status={req.status}
                                            />
                                        </div>

                                        <p className="mt-2 line-clamp-2 text-xs text-slate-700">
                                            {req.problem_description}
                                        </p>

                                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                            <PriorityBadge
                                                priority={req.priority_level}
                                            />
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="h-8 border-slate-200 text-xs"
                                            >
                                                <Link
                                                    href={`/ict-support/requests/${req.id}`}
                                                >
                                                    View Details
                                                    <ArrowUpRight className="ml-1 size-3.5" />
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
