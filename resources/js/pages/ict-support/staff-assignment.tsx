import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    CheckCircle2,
    Search,
    UserCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { useConfirm } from '@/components/confirm-provider';
import { PaginationBar } from '@/components/ict-support/PaginationBar';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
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
import { formatDateShort } from '@/lib/ict-support';
import type {
    PaginatedResponse,
    StaffAssignmentQueueItem,
    TechnicalStaffOption,
} from '@/types';

type Props = {
    requests: PaginatedResponse<StaffAssignmentQueueItem>;
    technicalStaff: TechnicalStaffOption[];
    stats: {
        unassigned: number;
        assigned: number;
        in_progress: number;
    };
    filters: {
        search: string;
        status: string;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function StaffAssignmentPage({
    requests,
    technicalStaff,
    stats,
    filters,
}: Props) {
    const { flash } = usePage<FlashProps>().props;
    const confirm = useConfirm();

    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [selectedStaffByReq, setSelectedStaffByReq] = useState<
        Record<number, string>
    >({});
    const [remarksByReq, setRemarksByReq] = useState<Record<number, string>>(
        {},
    );
    const [submittingId, setSubmittingId] = useState<number | null>(null);

    function applyFilter(overrides?: Partial<typeof filters>) {
        const next = { search, status: statusFilter, ...overrides };
        const params: Record<string, string> = {};

        if (next.search.trim() !== '') {
            params.search = next.search.trim();
        }

        if (next.status !== 'evaluated') {
            params.status = next.status;
        }

        router.get('/ict-support/staff-assignment', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    async function handleDispatch(item: StaffAssignmentQueueItem) {
        const staffId =
            selectedStaffByReq[item.id] ??
            (item.assigned_staff_id ? String(item.assigned_staff_id) : '');

        if (!staffId) {
            toast.error('Select a qualified technical staff member first.');

            return;
        }

        const staffMember = technicalStaff.find(
            (s) => String(s.id) === staffId,
        );
        const accepted = await confirm({
            title: 'Dispatch technical staff?',
            description: `Assign ${item.form_number} to ${staffMember?.name ?? 'selected technician'} under DPM Note 2.2?`,
            confirmLabel: 'Dispatch Staff',
        });

        if (!accepted) {
            return;
        }

        router.post(
            `/ict-support/staff-assignment/${item.id}`,
            {
                assigned_staff_id: Number(staffId),
                remarks: remarksByReq[item.id] ?? '',
            },
            {
                preserveScroll: true,
                onStart: () => setSubmittingId(item.id),
                onFinish: () => setSubmittingId(null),
                onSuccess: () => {
                    toast.success(`Dispatched ${item.form_number}.`);
                },
            },
        );
    }

    return (
        <>
            <Head title="Staff Assignment & Dispatch" />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-6">
                    <PageHeader
                        title="Staff Assignment & Dispatch"
                        description="DPM Note 2.2 / Note 3 - Match evaluated job requests to qualified ICT personnel and designated technicians."
                        icon={UserCheck}
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="border-slate-200 bg-white text-xs"
                            >
                                <Link href="/ict-support/technical-services">
                                    Open Technical Services
                                </Link>
                            </Button>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    <div className="grid grid-cols-3 gap-4">
                        {[
                            {
                                label: 'Ready for Dispatch',
                                value: stats.unassigned,
                            },
                            { label: 'Dispatched', value: stats.assigned },
                            { label: 'In Service', value: stats.in_progress },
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

                    {/* Active Roster Summary */}
                    <section className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div className="mb-3 flex items-center gap-2 text-xs font-semibold text-ustp-navy">
                            <Users className="size-4" />
                            Assignable Technical Staff ({technicalStaff.length})
                        </div>
                        <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                            {technicalStaff.map((member) => (
                                <div
                                    key={member.id}
                                    className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold text-slate-800">
                                            {member.name}
                                        </p>
                                        <p className="truncate text-[11px] text-slate-500">
                                            {member.expertise ||
                                                member.role_label}
                                            {member.campus_name
                                                ? ` | ${member.campus_name}`
                                                : ''}
                                        </p>
                                    </div>
                                    <Badge
                                        variant="outline"
                                        className="border-slate-200 bg-white text-[10px]"
                                    >
                                        {member.active_tasks_count} active
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    </section>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter();
                        }}
                        className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row"
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search request no., requestor, or issue..."
                                className="border-slate-200 pl-9 text-xs"
                            />
                        </div>
                        <Select
                            value={statusFilter}
                            onValueChange={(val) => {
                                setStatusFilter(val);
                                applyFilter({ status: val });
                            }}
                        >
                            <SelectTrigger className="w-full border-slate-200 text-xs sm:w-48">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="evaluated">
                                    Ready to Dispatch (Evaluated)
                                </SelectItem>
                                <SelectItem value="assigned">
                                    Assigned
                                </SelectItem>
                                <SelectItem value="in_progress">
                                    In Progress
                                </SelectItem>
                                <SelectItem value="all">
                                    All Dispatchable
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            type="submit"
                            size="sm"
                            className="h-9 bg-ustp-navy px-4 text-xs text-white"
                        >
                            Filter
                        </Button>
                    </form>

                    {requests.data.length === 0 ? (
                        <div className="flex min-h-64 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white px-6 text-center">
                            <CheckCircle2 className="mb-3 size-10 text-emerald-600" />
                            <h2 className="text-sm font-semibold text-slate-800">
                                No requests in this dispatch view
                            </h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Evaluate incoming requests first or switch the status filter.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {requests.data.map((item) => {
                                const selectedVal =
                                    selectedStaffByReq[item.id] ??
                                    (item.assigned_staff_id
                                        ? String(item.assigned_staff_id)
                                        : '');

                                return (
                                    <div
                                        key={item.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={`/ict-support/requests/${item.id}`}
                                                        className="text-sm font-semibold text-ustp-navy hover:underline"
                                                    >
                                                        {item.form_number}
                                                    </Link>
                                                    <WorkflowStatusBadge
                                                        status={item.status}
                                                    />
                                                    <PriorityBadge
                                                        priority={
                                                            item.priority_level
                                                        }
                                                    />
                                                </div>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    {item.requester?.name} (
                                                    {item.department?.name ??
                                                        item.campus?.name ??
                                                        'USTP'}
                                                    ) - Requested{' '}
                                                    {formatDateShort(
                                                        item.requested_at,
                                                    )}
                                                </p>
                                            </div>
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="h-8 border-slate-200 text-xs"
                                            >
                                                <Link
                                                    href={`/ict-support/requests/${item.id}`}
                                                >
                                                    Details
                                                    <ArrowUpRight className="ml-1 size-3.5" />
                                                </Link>
                                            </Button>
                                        </div>

                                        <p className="mt-2.5 text-xs leading-5 text-slate-700">
                                            {item.problem_description}
                                        </p>

                                        <div className="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-12 sm:items-end">
                                            <div className="sm:col-span-5">
                                                <Label className="text-[11px] text-slate-600">
                                                    Assign Technical Staff
                                                </Label>
                                                <Select
                                                    value={selectedVal}
                                                    onValueChange={(val) =>
                                                        setSelectedStaffByReq(
                                                            (prev) => ({
                                                                ...prev,
                                                                [item.id]: val,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 border-slate-300 text-xs">
                                                        <SelectValue placeholder="Choose technician..." />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {technicalStaff.map(
                                                            (staff) => (
                                                                <SelectItem
                                                                    key={
                                                                        staff.id
                                                                    }
                                                                    value={String(
                                                                        staff.id,
                                                                    )}
                                                                >
                                                                    {staff.name}{' '}
                                                                    (
                                                                    {staff.expertise ||
                                                                        staff.role_label}
                                                                    {staff.campus_name
                                                                        ? ` | ${staff.campus_name}`
                                                                        : ''}{' '}
                                                                    -{' '}
                                                                    {
                                                                        staff.active_tasks_count
                                                                    }{' '}
                                                                    active)
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div className="sm:col-span-5">
                                                <Label className="text-[11px] text-slate-600">
                                                    Dispatch Notes (Optional)
                                                </Label>
                                                <Input
                                                    value={
                                                        remarksByReq[item.id] ??
                                                        ''
                                                    }
                                                    onChange={(e) =>
                                                        setRemarksByReq(
                                                            (prev) => ({
                                                                ...prev,
                                                                [item.id]:
                                                                    e.target
                                                                        .value,
                                                            }),
                                                        )
                                                    }
                                                    placeholder="Instructions for technician..."
                                                    className="mt-1 border-slate-300 text-xs"
                                                />
                                            </div>

                                            <div className="sm:col-span-2">
                                                <Button
                                                    type="button"
                                                    disabled={
                                                        submittingId ===
                                                            item.id ||
                                                        !selectedVal
                                                    }
                                                    onClick={() =>
                                                        handleDispatch(item)
                                                    }
                                                    className="h-9 w-full bg-ustp-gold text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                                >
                                                    {item.assigned_staff
                                                        ? 'Reassign'
                                                        : 'Dispatch'}
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}

                            <PaginationBar paginator={requests} />
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
