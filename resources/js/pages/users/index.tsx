import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Search,
    Settings2,
    UserCheck,
    UserPlus,
    UserX,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    approvals,
    update,
} from '@/actions/App/Http/Controllers/UserController';
import { useConfirm } from '@/components/confirm-provider';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInitials } from '@/hooks/use-initials';

type CampusOption = {
    id: number;
    code: string;
    name: string;
    is_default: boolean;
};

type UserRow = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    department: string | null;
    campus_id?: number | null;
    campus?: { id: number; code: string; name: string } | null;
    is_designated_technician?: boolean;
    expertise?: string | null;
    ict_authority_level?: string | null;
    status: string;
    role: { role_name: string } | null;
    employment_type?: string | null;
    created_at: string;
};

type Props = {
    status?: string | null;
    error?: string | null;
    errors?: Record<string, string>;
    pendingCount: number;
    activeUsers: UserRow[];
    deactivatedUsers: UserRow[];
    campuses?: CampusOption[];
};

const roleLabels: Record<string, string> = {
    faculty: 'Faculty',
    student: 'Student',
    ict_admin: 'ICT Administrator',
};

const roleFilterOptions = [
    { value: 'all', label: 'All' },
    { value: 'faculty', label: 'Faculty' },
    { value: 'non_teaching', label: 'Non-Teaching' },
    { value: 'student', label: 'Student' },
] as const;

function isNonTeaching(user: UserRow) {
    return (
        user.role?.role_name === 'faculty' &&
        user.employment_type === 'non_teaching'
    );
}

function displayRole(user: UserRow) {
    if (isNonTeaching(user)) {
        return 'Non-Teaching';
    }

    return roleLabels[user.role?.role_name ?? ''] ?? '—';
}

export default function UsersIndex({
    pendingCount,
    activeUsers,
    deactivatedUsers,
    campuses = [],
}: Props) {
    const confirm = useConfirm();
    const getInitials = useInitials();
    const [processingId, setProcessingId] = useState<number | null>(null);
    const [searchActive, setSearchActive] = useState('');
    const [roleFilter, setRoleFilter] = useState('all');
    const [activePage, setActivePage] = useState(1);
    const [deactivatedPage, setDeactivatedPage] = useState(1);
    const [editingUser, setEditingUser] = useState<UserRow | null>(null);
    const [showCreateStaff, setShowCreateStaff] = useState(false);
    const usersPerPage = 15;

    const defaultCampusId =
        campuses.find((c) => c.is_default)?.id ?? campuses[0]?.id ?? '';

    const editForm = useForm({
        campus_id: '',
        is_designated_technician: false,
        expertise: '',
        ict_authority_level: 'coordinator',
    });

    const createStaffForm = useForm({
        name: '',
        email: '',
        password: '',
        account_type: 'non_teaching',
        campus_id: String(defaultCampusId),
        department: '',
        position: '',
        expertise: '',
        is_designated_technician: true,
        ict_authority_level: 'coordinator',
    });

    function openEditUser(user: UserRow) {
        setEditingUser(user);
        editForm.clearErrors();
        editForm.setData({
            campus_id: user.campus_id
                ? String(user.campus_id)
                : String(defaultCampusId),
            is_designated_technician: Boolean(user.is_designated_technician),
            expertise: user.expertise ?? '',
            ict_authority_level: user.ict_authority_level ?? 'coordinator',
        });
    }

    function submitEditUser(e: React.FormEvent) {
        e.preventDefault();

        if (!editingUser) {
            return;
        }

        const payload: Record<string, unknown> = {
            campus_id: Number(editForm.data.campus_id),
        };

        if (isNonTeaching(editingUser)) {
            payload.is_designated_technician =
                editForm.data.is_designated_technician;
            payload.expertise = editForm.data.expertise;
        }

        if (editingUser.role?.role_name === 'ict_admin') {
            payload.ict_authority_level = editForm.data.ict_authority_level;
            payload.expertise = editForm.data.expertise;
        }

        router.put(update.url(editingUser.id), payload as never, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    `Updated campus & ICT assignment for ${editingUser.name}.`,
                );
                setEditingUser(null);
            },
        });
    }

    function matchesRole(user: UserRow) {
        if (roleFilter === 'all') {
            return true;
        }

        if (roleFilter === 'student') {
            return user.role?.role_name === 'student';
        }

        if (roleFilter === 'non_teaching') {
            return isNonTeaching(user);
        }

        if (roleFilter === 'faculty') {
            return user.role?.role_name === 'faculty' && !isNonTeaching(user);
        }

        return false;
    }

    async function deactivateUser(id: number) {
        const confirmed = await confirm({
            title: 'Deactivate account',
            description:
                'Deactivate this account? They will no longer be able to log in.',
            confirmLabel: 'Deactivate account',
            destructive: true,
        });

        if (confirmed) {
            setProcessingId(id);
            router.put(
                update.url(id),
                { status: 'inactive' },
                { onFinish: () => setProcessingId(null) },
            );
        }
    }

    function reactivateUser(id: number) {
        setProcessingId(id);
        router.put(
            update.url(id),
            { status: 'active' },
            { onFinish: () => setProcessingId(null) },
        );
    }

    const filteredDeactivated = deactivatedUsers.filter(matchesRole);

    const filteredActive = activeUsers.filter(matchesRole).filter((user) => {
        const q = searchActive.toLowerCase();

        return (
            user.name.toLowerCase().includes(q) ||
            user.email.toLowerCase().includes(q) ||
            user.department?.toLowerCase().includes(q) ||
            displayRole(user).toLowerCase().includes(q)
        );
    });

    const activePageCount = Math.max(
        1,
        Math.ceil(filteredActive.length / usersPerPage),
    );
    const currentActivePage = Math.min(activePage, activePageCount);
    const visibleActive = filteredActive.slice(
        (currentActivePage - 1) * usersPerPage,
        currentActivePage * usersPerPage,
    );

    const deactivatedPageCount = Math.max(
        1,
        Math.ceil(filteredDeactivated.length / usersPerPage),
    );
    const currentDeactivatedPage = Math.min(
        deactivatedPage,
        deactivatedPageCount,
    );
    const visibleDeactivated = filteredDeactivated.slice(
        (currentDeactivatedPage - 1) * usersPerPage,
        currentDeactivatedPage * usersPerPage,
    );

    return (
        <>
            <Head title="User Management" />

            <div className="min-h-full flex-1 bg-slate-50 text-slate-800">
                <div className="relative flex flex-1 flex-col gap-6 overflow-hidden p-4 md:p-6 lg:p-8">
                    <PageHeader
                        title="User Management"
                        description="Approve registrations and manage active or deactivated accounts."
                        icon={Users}
                        actions={
                            <div className="flex flex-wrap items-center gap-2">
                                {campuses.length > 0 && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => {
                                            createStaffForm.clearErrors();
                                            setShowCreateStaff(true);
                                        }}
                                        className="h-10 bg-ustp-gold text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                    >
                                        <UserPlus className="mr-1.5 size-4" />
                                        Add Campus Staff / Admin
                                    </Button>
                                )}
                                <Link
                                    href={approvals.url()}
                                    className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 shadow-sm transition hover:border-ustp-navy/40 hover:text-ustp-navy"
                                >
                                    <ClipboardCheck className="size-4" />
                                    Pending approvals
                                    {pendingCount > 0 && (
                                        <span className="inline-flex min-w-5 items-center justify-center rounded-full bg-ustp-navy px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                            {pendingCount}
                                        </span>
                                    )}
                                </Link>
                            </div>
                        }
                    />

                    <div
                        className="flex flex-wrap gap-2"
                        aria-label="Filter users by role"
                    >
                        {roleFilterOptions.map((option) => (
                            <Button
                                key={option.value}
                                variant={
                                    roleFilter === option.value
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={roleFilter === option.value}
                                onClick={() => {
                                    setRoleFilter(option.value);
                                    setActivePage(1);
                                    setDeactivatedPage(1);
                                }}
                            >
                                {option.label}
                            </Button>
                        ))}
                    </div>

                    {/* Active Users */}
                    <section className="relative">
                        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                                    <Users className="size-4" />
                                </div>

                                <div>
                                    <p className="text-sm font-medium text-slate-600">
                                        Active Users
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        {activeUsers.length} user
                                        {activeUsers.length !== 1
                                            ? 's'
                                            : ''}{' '}
                                        registered
                                    </p>
                                </div>
                            </div>

                            <div className="relative w-full max-w-xs">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />

                                <Input
                                    value={searchActive}
                                    onChange={(e) => {
                                        setSearchActive(e.target.value);
                                        setActivePage(1);
                                    }}
                                    placeholder="Search active..."
                                    className="h-9 border-slate-300 bg-white pl-9 text-xs text-slate-800 placeholder:text-slate-400 focus-visible:border-ustp-navy focus-visible:ring-1 focus-visible:ring-ustp-navy/25"
                                />
                            </div>
                        </div>

                        {filteredActive.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50 py-12 text-center">
                                <Users className="mb-3 size-8 text-slate-400" />
                                <p className="text-sm text-slate-400">
                                    {searchActive
                                        ? 'No matching active users'
                                        : 'No active users yet.'}
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-180 text-sm">
                                        <thead>
                                            <tr className="border-b border-slate-200 bg-slate-50">
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Name
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Email
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Role
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Department
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Campus
                                                </th>
                                                <th className="px-5 py-3.5" />
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {visibleActive.map((user) => (
                                                <tr
                                                    key={user.id}
                                                    className="border-b border-slate-200 transition-colors last:border-0 hover:bg-slate-50"
                                                >
                                                    <td className="px-5 py-4">
                                                        <div className="flex items-center gap-3">
                                                            <Avatar className="size-8 shrink-0 rounded-lg">
                                                                {user.avatar ? (
                                                                    <AvatarImage
                                                                        src={
                                                                            user.avatar
                                                                        }
                                                                        alt={
                                                                            user.name
                                                                        }
                                                                        className="object-cover"
                                                                    />
                                                                ) : null}
                                                                <AvatarFallback className="rounded-lg bg-ustp-navy text-[10px] font-bold text-ustp-gold">
                                                                    {getInitials(
                                                                        user.name,
                                                                    )}
                                                                </AvatarFallback>
                                                            </Avatar>
                                                            <span className="font-medium text-slate-600">
                                                                {user.name}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        {user.email}
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span>{displayRole(user)}</span>
                                                            {user.is_designated_technician && (
                                                                <Badge className="bg-amber-100 text-[10px] text-amber-800">
                                                                    ICT Tech
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        {user.department ?? '—'}
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-500">
                                                        {user.campus?.name ?? '—'}
                                                    </td>
                                                    <td className="px-5 py-4 text-right">
                                                        <div className="inline-flex items-center gap-1.5">
                                                            {campuses.length >
                                                                0 && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        openEditUser(
                                                                            user,
                                                                        )
                                                                    }
                                                                    className="h-8 border-slate-200 px-2.5 text-xs text-slate-700"
                                                                >
                                                                    <Settings2 className="mr-1 size-3" />
                                                                    Campus / ICT
                                                                </Button>
                                                            )}
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    processingId ===
                                                                    user.id
                                                                }
                                                                onClick={() =>
                                                                    deactivateUser(
                                                                        user.id,
                                                                    )
                                                                }
                                                                className="h-8 border-rose-200 bg-white px-3 text-xs text-rose-600 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700"
                                                            >
                                                                <UserX className="mr-1 size-3" />
                                                                Deactivate
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {activePageCount > 1 && (
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3">
                                        <p className="text-[11px] text-slate-400">
                                            Showing {visibleActive.length} of{' '}
                                            {filteredActive.length}
                                        </p>
                                        <div className="flex items-center gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    currentActivePage === 1
                                                }
                                                onClick={() =>
                                                    setActivePage((value) =>
                                                        Math.max(1, value - 1),
                                                    )
                                                }
                                                className="h-7 px-2.5 text-[11px]"
                                            >
                                                <ChevronLeft className="size-3.5" />
                                                Prev
                                            </Button>
                                            <span className="text-[11px] text-slate-500">
                                                Page {currentActivePage} of{' '}
                                                {activePageCount}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    currentActivePage ===
                                                    activePageCount
                                                }
                                                onClick={() =>
                                                    setActivePage((value) =>
                                                        Math.min(
                                                            activePageCount,
                                                            value + 1,
                                                        ),
                                                    )
                                                }
                                                className="h-7 px-2.5 text-[11px]"
                                            >
                                                Next
                                                <ChevronRight className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}
                    </section>

                    {/* Deactivated Users */}
                    <section className="relative">
                        <div className="mb-4 flex items-center gap-2">
                            <div className="flex size-8 items-center justify-center rounded-lg bg-rose-100 text-rose-700">
                                <UserX className="size-4" />
                            </div>

                            <div>
                                <p className="text-sm font-medium text-slate-600">
                                    Deactivated
                                </p>
                                <p className="text-xs text-slate-500">
                                    {deactivatedUsers.length} account
                                    {deactivatedUsers.length !== 1
                                        ? 's'
                                        : ''}{' '}
                                    cannot log in
                                </p>
                            </div>
                        </div>

                        {filteredDeactivated.length === 0 ? (
                            <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50 py-12 text-center">
                                <UserX className="mb-3 size-8 text-slate-400" />
                                <p className="text-sm text-slate-400">
                                    No deactivated accounts.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-180 text-sm">
                                        <thead>
                                            <tr className="border-b border-slate-200 bg-slate-50">
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Name
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Email
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Role
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Department
                                                </th>
                                                <th className="px-5 py-3.5 text-left text-[10px] font-semibold tracking-[0.12em] text-slate-400 uppercase">
                                                    Campus
                                                </th>
                                                <th className="px-5 py-3.5" />
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {visibleDeactivated.map((user) => (
                                                <tr
                                                    key={user.id}
                                                    className="border-b border-slate-200 transition-colors last:border-0 hover:bg-slate-50"
                                                >
                                                    <td className="px-5 py-4">
                                                        <div className="flex items-center gap-3">
                                                            <Avatar className="size-8 shrink-0 rounded-lg">
                                                                {user.avatar ? (
                                                                    <AvatarImage
                                                                        src={
                                                                            user.avatar
                                                                        }
                                                                        alt={
                                                                            user.name
                                                                        }
                                                                        className="object-cover"
                                                                    />
                                                                ) : null}
                                                                <AvatarFallback className="rounded-lg bg-slate-200 text-[10px] font-bold text-slate-500">
                                                                    {getInitials(
                                                                        user.name,
                                                                    )}
                                                                </AvatarFallback>
                                                            </Avatar>
                                                            <span className="font-medium text-slate-600">
                                                                {user.name}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        {user.email}
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        {displayRole(user)}
                                                    </td>
                                                    <td className="px-5 py-4 text-xs text-slate-400">
                                                        {user.department ?? '—'}
                                                    </td>
                                                    <td className="px-5 py-4 text-right">
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                processingId ===
                                                                user.id
                                                            }
                                                            onClick={() =>
                                                                reactivateUser(
                                                                    user.id,
                                                                )
                                                            }
                                                            className="h-8 bg-emerald-600 px-3 text-xs text-white shadow-lg shadow-emerald-600/20 hover:bg-emerald-700"
                                                        >
                                                            <UserCheck className="mr-1 size-3" />
                                                            Reactivate
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {deactivatedPageCount > 1 && (
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3">
                                        <p className="text-[11px] text-slate-400">
                                            Showing {visibleDeactivated.length}{' '}
                                            of {filteredDeactivated.length}
                                        </p>
                                        <div className="flex items-center gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    currentDeactivatedPage === 1
                                                }
                                                onClick={() =>
                                                    setDeactivatedPage(
                                                        (value) =>
                                                            Math.max(
                                                                1,
                                                                value - 1,
                                                            ),
                                                    )
                                                }
                                                className="h-7 px-2.5 text-[11px]"
                                            >
                                                <ChevronLeft className="size-3.5" />
                                                Prev
                                            </Button>
                                            <span className="text-[11px] text-slate-500">
                                                Page {currentDeactivatedPage} of{' '}
                                                {deactivatedPageCount}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    currentDeactivatedPage ===
                                                    deactivatedPageCount
                                                }
                                                onClick={() =>
                                                    setDeactivatedPage(
                                                        (value) =>
                                                            Math.min(
                                                                deactivatedPageCount,
                                                                value + 1,
                                                            ),
                                                    )
                                                }
                                                className="h-7 px-2.5 text-[11px]"
                                            >
                                                Next
                                                <ChevronRight className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}
                    </section>
                </div>
            </div>

            {/* Edit Campus & ICT Designation Dialog */}
            <Dialog
                open={editingUser !== null}
                onOpenChange={(open) => !open && setEditingUser(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Campus &amp; ICT Role Assignment</DialogTitle>
                        <DialogDescription>
                            Configure campus scope and ICT support privileges for{' '}
                            {editingUser?.name}.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitEditUser} className="space-y-4">
                        <div>
                            <Label className="text-xs">Assigned Campus</Label>
                            <Select
                                value={editForm.data.campus_id}
                                onValueChange={(val) =>
                                    editForm.setData('campus_id', val)
                                }
                            >
                                <SelectTrigger className="mt-1.5">
                                    <SelectValue placeholder="Select campus" />
                                </SelectTrigger>
                                <SelectContent>
                                    {campuses.map((campus) => (
                                        <SelectItem
                                            key={campus.id}
                                            value={String(campus.id)}
                                        >
                                            {campus.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {editingUser && isNonTeaching(editingUser) && (
                            <label className="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs font-medium text-slate-700">
                                <Checkbox
                                    checked={
                                        editForm.data.is_designated_technician
                                    }
                                    onCheckedChange={(c) =>
                                        editForm.setData(
                                            'is_designated_technician',
                                            c === true,
                                        )
                                    }
                                />
                                Designate as ICT Technical Staff (receives
                                repair dispatches &amp; submits technical
                                reports)
                            </label>
                        )}

                        {editingUser?.role?.role_name === 'ict_admin' && (
                            <div>
                                <Label className="text-xs">
                                    ICT Authority Level
                                </Label>
                                <Select
                                    value={editForm.data.ict_authority_level}
                                    onValueChange={(val) =>
                                        editForm.setData(
                                            'ict_authority_level',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger className="mt-1.5">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="coordinator">
                                            ICT Coordinator / Head, TSU
                                        </SelectItem>
                                        <SelectItem value="director">
                                            ICT Director (Repair Approver)
                                        </SelectItem>
                                        <SelectItem value="staff">
                                            ICT Intake Staff Only
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        {editingUser &&
                            (isNonTeaching(editingUser) ||
                                editingUser.role?.role_name === 'ict_admin') && (
                                <div>
                                    <Label className="text-xs">
                                        Technical Expertise / Specialization
                                    </Label>
                                    <Input
                                        value={editForm.data.expertise}
                                        onChange={(e) =>
                                            editForm.setData(
                                                'expertise',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. Network, Hardware Repair, Microsoft 365"
                                        className="mt-1.5"
                                    />
                                </div>
                            )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditingUser(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                className="bg-ustp-navy text-white hover:bg-ustp-navy-dark"
                            >
                                Save Changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Add Campus Staff / ICT Admin Dialog */}
            <Dialog open={showCreateStaff} onOpenChange={setShowCreateStaff}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Provision Campus Staff or ICT Admin</DialogTitle>
                        <DialogDescription>
                            Create an active account assigned to a specific USTP
                            campus for ICT operations or non-teaching technical
                            support.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            createStaffForm.post('/users', {
                                preserveScroll: true,
                                onSuccess: () => {
                                    toast.success('Account created.');
                                    createStaffForm.reset();
                                    setShowCreateStaff(false);
                                },
                            });
                        }}
                        className="space-y-3"
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Full Name</Label>
                                <Input
                                    value={createStaffForm.data.name}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="mt-1"
                                />
                                <InputError
                                    message={createStaffForm.errors.name}
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Email Address</Label>
                                <Input
                                    type="email"
                                    value={createStaffForm.data.email}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'email',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="mt-1"
                                />
                                <InputError
                                    message={createStaffForm.errors.email}
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Account Role</Label>
                                <Select
                                    value={createStaffForm.data.account_type}
                                    onValueChange={(val) =>
                                        createStaffForm.setData(
                                            'account_type',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger className="mt-1">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="non_teaching">
                                            Non-Teaching Personnel / ICT Tech
                                        </SelectItem>
                                        <SelectItem value="ict_admin">
                                            Campus ICT Administrator
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label className="text-xs">Assigned Campus</Label>
                                <Select
                                    value={createStaffForm.data.campus_id}
                                    onValueChange={(val) =>
                                        createStaffForm.setData(
                                            'campus_id',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger className="mt-1">
                                        <SelectValue placeholder="Select campus" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {campuses.map((campus) => (
                                            <SelectItem
                                                key={campus.id}
                                                value={String(campus.id)}
                                            >
                                                {campus.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={createStaffForm.errors.campus_id}
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Department</Label>
                                <Input
                                    value={createStaffForm.data.department}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'department',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="ICT Office"
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">
                                    Position / Title
                                </Label>
                                <Input
                                    value={createStaffForm.data.position}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'position',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="ICT Technical Staff"
                                    className="mt-1"
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label className="text-xs">Expertise</Label>
                                <Input
                                    value={createStaffForm.data.expertise}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'expertise',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Hardware & Network Support"
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">
                                    Initial Password (min 8 chars)
                                </Label>
                                <Input
                                    type="password"
                                    value={createStaffForm.data.password}
                                    onChange={(e) =>
                                        createStaffForm.setData(
                                            'password',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="mt-1"
                                />
                                <InputError
                                    message={createStaffForm.errors.password}
                                />
                            </div>
                        </div>

                        {createStaffForm.data.account_type === 'non_teaching' ? (
                            <label className="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                                <Checkbox
                                    checked={
                                        createStaffForm.data
                                            .is_designated_technician
                                    }
                                    onCheckedChange={(c) =>
                                        createStaffForm.setData(
                                            'is_designated_technician',
                                            c === true,
                                        )
                                    }
                                />
                                Designate immediately as assignable ICT Technician
                            </label>
                        ) : (
                            <div>
                                <Label className="text-xs">
                                    ICT Authority Level
                                </Label>
                                <Select
                                    value={
                                        createStaffForm.data.ict_authority_level
                                    }
                                    onValueChange={(val) =>
                                        createStaffForm.setData(
                                            'ict_authority_level',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger className="mt-1">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="coordinator">
                                            ICT Coordinator / Head, TSU
                                        </SelectItem>
                                        <SelectItem value="director">
                                            ICT Director (Repair Approver)
                                        </SelectItem>
                                        <SelectItem value="staff">
                                            ICT Intake Staff Only
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        <DialogFooter className="pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowCreateStaff(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={createStaffForm.processing}
                                className="bg-ustp-navy text-white hover:bg-ustp-navy-dark"
                            >
                                Create Account
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
