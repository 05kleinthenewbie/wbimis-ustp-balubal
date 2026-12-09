import { Head, Link, router } from '@inertiajs/react';
import { Archive, ArrowUpRight, Search, Star, X } from 'lucide-react';
import { useState } from 'react';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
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
import { formatDateShort } from '@/lib/ict-support';
import type { ClosedRequestItem, PaginatedResponse } from '@/types';

type Props = {
    requests: PaginatedResponse<ClosedRequestItem>;
    filters: {
        search: string;
        outcome: string;
    };
};

export default function ClosedRequestsPage({ requests, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [outcome, setOutcome] = useState(filters.outcome || 'all');

    function applyFilters(nextSearch = search, nextOutcome = outcome) {
        router.get(
            '/ict-support/closed',
            {
                search: nextSearch || undefined,
                outcome: nextOutcome || 'all',
            },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Closed Requests Archive" />

            <div className="space-y-6 p-4 sm:p-6">
                <PageHeader
                    title="Closed & Archived Requests"
                    description="Permanent historical archive of formally closed and rejected ICT Technical Support requests."
                    icon={Archive}
                />

                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="relative min-w-60 flex-1">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    applyFilters(search, outcome);
                                }
                            }}
                            placeholder="Search form number, requestor, or problem description..."
                            className="pl-9"
                        />
                    </div>

                    <Select
                        value={outcome}
                        onValueChange={(value) => {
                            setOutcome(value);
                            applyFilters(search, value);
                        }}
                    >
                        <SelectTrigger className="w-48">
                            <SelectValue placeholder="Filter outcome" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Closed & Rejected
                            </SelectItem>
                            <SelectItem value="closed">
                                Formally Closed Only
                            </SelectItem>
                            <SelectItem value="rejected">
                                Rejected Only
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        onClick={() => applyFilters(search, outcome)}
                        className="bg-[#1a1851] text-white hover:bg-[#1a1851]/90"
                    >
                        Apply
                    </Button>

                    {(search || outcome !== 'all') && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                setOutcome('all');
                                applyFilters('', 'all');
                            }}
                        >
                            <X className="mr-1 size-4" />
                            Reset
                        </Button>
                    )}
                </div>

                {requests.data.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                        <Archive className="mx-auto size-8 text-slate-400" />
                        <p className="mt-2 text-sm font-medium text-slate-700 dark:text-slate-300">
                            No closed or rejected requests match your filter.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-800/50">
                                    <tr>
                                        <th className="px-4 py-3">Request</th>
                                        <th className="px-4 py-3">
                                            Requestor & Unit
                                        </th>
                                        <th className="px-4 py-3">Services</th>
                                        <th className="px-4 py-3">Priority</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Rating</th>
                                        <th className="px-4 py-3">Closed</th>
                                        <th className="px-4 py-3 text-right">
                                            Action
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {requests.data.map((jr) => (
                                        <tr
                                            key={jr.id}
                                            className="hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                                        >
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/ict-support/requests/${jr.id}`}
                                                    className="font-bold text-[#1a1851] hover:underline dark:text-[#fcb315]"
                                                >
                                                    {jr.form_number}
                                                </Link>
                                                <p className="mt-0.5 line-clamp-1 max-w-64 text-[11px] text-slate-500">
                                                    {jr.problem_description}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-slate-700 dark:text-slate-300">
                                                <div className="font-medium">
                                                    {jr.requester?.name ??
                                                        'N/A'}
                                                </div>
                                                <div className="text-[11px] text-slate-500">
                                                    {jr.department?.name ??
                                                        'General'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    {jr.services.map((svc) => (
                                                        <Badge
                                                            key={svc.id}
                                                            variant="outline"
                                                            className="text-[10px]"
                                                        >
                                                            {svc.service_type_name ??
                                                                'Service'}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <PriorityBadge
                                                    priority={jr.priority_level}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <WorkflowStatusBadge
                                                    status={jr.status}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                {jr.rating !== null ? (
                                                    <span className="inline-flex items-center gap-1 font-semibold text-amber-700">
                                                        <Star className="size-3.5 fill-[#fcb315] text-[#fcb315]" />
                                                        {jr.rating}/5
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-400">
                                                        N/A
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 dark:text-slate-400">
                                                <div>
                                                    {formatDateShort(
                                                        jr.closed_at,
                                                    )}
                                                </div>
                                                {jr.closed_by?.name && (
                                                    <div className="text-[11px] text-slate-500">
                                                        by {jr.closed_by.name}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={`/ict-support/requests/${jr.id}`}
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
                    </div>
                )}

                <PaginationBar paginator={requests} />
            </div>
        </>
    );
}
