import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    BarChart3,
    Bell,
    Building2,
    Calendar,
    CalendarCheck,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    ClipboardList,
    FileBarChart2,
    FileCheck2,
    FilePlus2,
    Hammer,
    Headset,
    History,
    Inbox,
    LayoutDashboard,
    Package,
    Palette,
    Settings,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    UserCheck,
    UserRound,
    Users,
    Wrench,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { edit as appearanceEdit } from '@/routes/appearance';
import { index as notificationsIndex } from '@/routes/notifications';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const dashboardUrl = '/dashboard';
    const {
        auth,
        unreadNotificationsCount,
        pendingApprovalsCount,
        pendingBookingsCount,
        ictSupportAccess,
        ictSupportBadges,
    } = usePage().props as {
        auth?: { user?: { role?: { role_name?: string } } };
        unreadNotificationsCount?: number;
        pendingApprovalsCount?: number;
        pendingBookingsCount?: number;
        ictSupportAccess?: {
            canViewRequests?: boolean;
            canCreateRequest?: boolean;
            isIctPersonnel?: boolean;
            isIctCoordinator?: boolean;
            isIctDirector?: boolean;
            isDesignatedTechnician?: boolean;
            canViewReports?: boolean;
        };
        ictSupportBadges?: {
            incoming?: number;
            pendingEvaluation?: number;
            pendingAssignment?: number;
            technicalServices?: number;
            awaitingVerification?: number;
            repairApprovals?: number;
        };
    };
    const roleName = auth?.user?.role?.role_name;
    const unreadCount = Number(unreadNotificationsCount ?? 0);
    const pendingApprovalCount = Number(pendingApprovalsCount ?? 0);
    const pendingBookingCount = Number(pendingBookingsCount ?? 0);
    const incomingSupportCount = Number(ictSupportBadges?.incoming ?? 0);
    const pendingEvaluationCount = Number(
        ictSupportBadges?.pendingEvaluation ?? 0,
    );
    const pendingAssignmentCount = Number(
        ictSupportBadges?.pendingAssignment ?? 0,
    );
    const technicalServicesCount = Number(
        ictSupportBadges?.technicalServices ?? 0,
    );
    const awaitingVerificationCount = Number(
        ictSupportBadges?.awaitingVerification ?? 0,
    );
    const repairApprovalsCount = Number(
        ictSupportBadges?.repairApprovals ?? 0,
    );
    const canViewIctRequests = ictSupportAccess?.canViewRequests ?? true;
    const canCreateIctRequest = ictSupportAccess?.canCreateRequest ?? true;
    const isIctCoordinator =
        ictSupportAccess?.isIctCoordinator ?? roleName === 'ict_admin';
    const isIctDirector = ictSupportAccess?.isIctDirector ?? false;
    const isDesignatedTechnician =
        ictSupportAccess?.isDesignatedTechnician ?? false;
    const canViewIctReports = ictSupportAccess?.canViewReports ?? false;

    const ictAdminSupportChildren: NavItem[] = [
        {
            title: 'ICT Dashboard',
            href: '/ict-support/dashboard',
            icon: LayoutDashboard,
        },
        ...(canCreateIctRequest
            ? [
                  {
                      title: 'Submit Job Request',
                      href: '/ict-support/requests/create',
                      icon: FilePlus2,
                  },
              ]
            : []),
        ...(canViewIctRequests
            ? [
                  {
                      title: 'Job Requests',
                      href: '/ict-support/requests',
                      icon: ClipboardList,
                  },
              ]
            : []),
        {
            title: 'Incoming Requests',
            href: '/ict-support/incoming',
            icon: Inbox,
            badge: incomingSupportCount,
        },
        ...(isIctCoordinator
            ? [
                  {
                      title: 'Request Evaluation',
                      href: '/ict-support/priority-evaluation',
                      icon: SlidersHorizontal,
                      badge: pendingEvaluationCount,
                  },
                  {
                      title: 'Staff Assignment',
                      href: '/ict-support/staff-assignment',
                      icon: UserCheck,
                      badge: pendingAssignmentCount,
                  },
              ]
            : []),
        {
            title: 'Technical Services',
            href: '/ict-support/technical-services',
            icon: Wrench,
            badge: technicalServicesCount,
        },
        {
            title: 'Technical Reports',
            href: '/ict-support/technical-reports',
            icon: FileCheck2,
        },
        ...(isIctDirector
            ? [
                  {
                      title: 'Repair Approvals',
                      href: '/ict-support/repair-approvals',
                      icon: ShieldCheck,
                      badge: repairApprovalsCount,
                  },
              ]
            : []),
        {
            title: 'Verification & Feedback',
            href: '/ict-support/verification-feedback',
            icon: ClipboardCheck,
            badge: awaitingVerificationCount,
        },
        {
            title: 'Closed Requests',
            href: '/ict-support/closed',
            icon: Archive,
        },
        ...(canViewIctReports
            ? [
                  {
                      title: 'ICT Support Reports',
                      href: '/ict-support/reports',
                      icon: FileBarChart2,
                  },
              ]
            : []),
    ];

    const requesterSupportChildren: NavItem[] = [
        ...(canViewIctRequests
            ? [
                  {
                      title: 'ICT Dashboard',
                      href: '/ict-support/dashboard',
                      icon: LayoutDashboard,
                  },
              ]
            : []),
        ...(canCreateIctRequest
            ? [
                  {
                      title:
                          roleName === 'student'
                              ? 'New Support Request'
                              : 'Submit Job Request',
                      href: '/ict-support/requests/create',
                      icon: FilePlus2,
                  },
              ]
            : []),
        ...(canViewIctRequests
            ? [
                  {
                      title: 'My Job Requests',
                      href: '/ict-support/requests',
                      icon: ClipboardList,
                  },
              ]
            : []),
        ...(isDesignatedTechnician
            ? [
                  {
                      title: 'Technical Services',
                      href: '/ict-support/technical-services',
                      icon: Wrench,
                      badge: technicalServicesCount,
                  },
                  {
                      title: 'Technical Reports',
                      href: '/ict-support/technical-reports',
                      icon: FileCheck2,
                  },
                  ...(canViewIctReports
                      ? [
                            {
                                title: 'ICT Support Reports',
                                href: '/ict-support/reports',
                                icon: FileBarChart2,
                            },
                        ]
                      : []),
              ]
            : []),
        ...(canViewIctRequests
            ? [
                  {
                      title: 'Verification & Feedback',
                      href: '/ict-support/verification-feedback',
                      icon: ClipboardCheck,
                  },
                  {
                      title: 'Closed Requests',
                      href: '/ict-support/closed',
                      icon: Archive,
                  },
              ]
            : []),
    ];

    const adminNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboardUrl, icon: LayoutDashboard },
        {
            title: 'ICT Technical Support',
            href: '/ict-support/requests',
            icon: Headset,
            badge: incomingSupportCount,
            children: ictAdminSupportChildren,
        },
        {
            title: 'Inventory',
            href: '/inventory',
            icon: Package,
            children: [
                {
                    title: 'All Items',
                    href: '/inventory',
                    icon: Package,
                },
                {
                    title: 'Monitor Shelf Life',
                    href: '/inventory/expirations',
                    icon: CalendarClock,
                },
                {
                    title: 'Defective',
                    href: '/inventory/defective',
                    icon: AlertTriangle,
                },
                {
                    title: 'Under Repair',
                    href: '/inventory/under-repair',
                    icon: Hammer,
                },
            ],
        },
        {
            title: 'Facility Booking',
            href: '/bookings',
            icon: Calendar,
            badge: pendingBookingCount,
            children: [
                {
                    title: 'Reservations',
                    href: '/bookings',
                    icon: CalendarCheck,
                },
                {
                    title: 'Facilities',
                    href: '/facilities',
                    icon: Building2,
                },
                {
                    title: 'Booking Approvals',
                    href: '/bookings/approvals',
                    icon: CheckCircle2,
                    badge: pendingBookingCount,
                },
            ],
        },
        {
            title: 'Laboratory Incident Recording',
            href: '/incidents',
            icon: AlertTriangle,
        },
        { title: 'Audit Log', href: '/audit-log', icon: History },
        { title: 'Reports', href: '/reports', icon: BarChart3 },
        {
            title: 'User Management',
            href: '/users',
            icon: Users,
            badge: pendingApprovalCount,
            children: [
                { title: 'All Users', href: '/users', icon: Users },
                {
                    title: 'Pending Approvals',
                    href: '/users/approvals',
                    icon: UserCheck,
                    badge: pendingApprovalCount,
                },
            ],
        },
    ];

    const facultyNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboardUrl, icon: LayoutDashboard },
        ...(requesterSupportChildren.length > 0
            ? [
                  {
                      title: 'ICT Technical Support',
                      href: '/ict-support/requests',
                      icon: Headset,
                      children: requesterSupportChildren,
                  },
              ]
            : []),
        {
            title: 'Facility Booking',
            href: '/bookings',
            icon: Calendar,
            children: [
                {
                    title: 'Reservations',
                    href: '/bookings',
                    icon: CalendarCheck,
                },
            ],
        },
    ];

    const studentNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboardUrl, icon: LayoutDashboard },
        ...(requesterSupportChildren.length > 0
            ? [
                  {
                      title: 'ICT Technical Support',
                      href: '/ict-support/requests',
                      icon: Headset,
                      children: requesterSupportChildren,
                  },
              ]
            : []),
    ];

    let mainNavItems: NavItem[] = facultyNavItems;

    if (roleName === 'student') {
        mainNavItems = studentNavItems;
    } else if (roleName === 'ict_admin') {
        mainNavItems = adminNavItems;
    }

    const communicationNavItems: NavItem[] = [
        {
            title: 'Notifications',
            href: notificationsIndex().url,
            icon: Bell,
            badge: unreadCount,
        },
    ];

    const accountNavItems: NavItem[] = [
        {
            title: 'Settings',
            href: profileEdit().url,
            icon: Settings,
            children: [
                {
                    title: 'Account',
                    href: profileEdit().url,
                    icon: UserRound,
                    children: [
                        {
                            title: 'Profile',
                            href: profileEdit().url,
                        },
                    ],
                },
                {
                    title: 'Security',
                    href: securityEdit().url,
                    icon: Shield,
                },
                {
                    title: 'Appearance',
                    href: appearanceEdit().url,
                    icon: Palette,
                },
                ...(roleName === 'ict_admin'
                    ? [
                          {
                              title: 'Campuses & Academics',
                              href: '/admin/settings',
                              icon: Building2,
                          },
                      ]
                    : []),
            ],
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="h-16 justify-center border-b border-ustp-gold/20 bg-ustp-navy px-3 py-0 group-data-[collapsible=icon]:h-12 group-data-[collapsible=icon]:px-1">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="h-auto hover:bg-transparent"
                        >
                            <Link href={dashboardUrl} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="sidebar-scroll py-2 pb-4">
                <NavMain items={mainNavItems} label="Main Menu" />
                <NavMain items={communicationNavItems} label="Communication" />
                <NavMain items={accountNavItems} label="Account" />
            </SidebarContent>

            <SidebarFooter className="relative z-10 shrink-0 border-t border-white/10 bg-ustp-navy p-3 shadow-[0_-8px_24px_rgba(18,16,63,0.35)] group-data-[collapsible=icon]:p-1">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
