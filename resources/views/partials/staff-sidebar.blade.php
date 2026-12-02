<aside id="staff-sidebar" class="staff-sidebar" aria-label="{{ auth()->user()->isAdmin() ? 'Super Admin' : (auth()->user()->isDepartmentAdmin() ? 'Department Admin' : 'Staff') }} navigation">
    <div class="sidebar-top">
        <a class="sidebar-brand" href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('staff.dashboard') }}">
            <img src="{{ asset('images/TickeTech_Logo_Transparent.png') }}" alt="Ticketech Edtech Support System">
        </a>
        <button class="sidebar-toggle" type="button" aria-label="Expand sidebar" aria-controls="staff-sidebar" aria-expanded="false" data-sidebar-toggle>
            <svg data-sidebar-toggle-icon="menu" aria-hidden="true" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
            <svg data-sidebar-toggle-icon="arrow" aria-hidden="true" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M6 3.75h12A2.25 2.25 0 0 1 20.25 6v12A2.25 2.25 0 0 1 18 20.25H6A2.25 2.25 0 0 1 3.75 18V6A2.25 2.25 0 0 1 6 3.75Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                <path d="M9.5 4v16.25m6.75-11.5-3 3 3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </button>
    </div>

    <nav class="sidebar-nav">
        <a class="sidebar-link {{ request()->routeIs('staff.dashboard', 'admin.dashboard') ? 'active' : '' }}" href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('staff.dashboard') }}" title="Dashboard">
            <span class="sidebar-icon" aria-hidden="true">
                <svg data-sidebar-icon="dashboard" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="m3.5 10 8.5-6.5 8.5 6.5M5.5 9v10.5h13V9" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="sidebar-link-label">Dashboard</span>
        </a>

        <a class="sidebar-link {{ request()->routeIs('staff.tickets', 'staff.ticket-detail') ? 'active' : '' }}" href="{{ route('staff.tickets') }}" title="Tickets">
            <span class="sidebar-icon" aria-hidden="true">
                <svg data-sidebar-icon="ticket" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M4 6.5A1.5 1.5 0 0 1 5.5 5h13A1.5 1.5 0 0 1 20 6.5V9a3 3 0 0 0 0 6v2.5a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 17.5V15a3 3 0 0 0 0-6V6.5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                    <path d="M9 8v1m0 3v1m0 3v1m4-8h3m-3 4h3m-3 4h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                </svg>
            </span>
            <span class="sidebar-link-label">Tickets</span>
        </a>

        <a class="sidebar-link {{ request()->routeIs('staff.reports') ? 'active' : '' }}" href="{{ route('staff.reports') }}" title="Reports">
            <span class="sidebar-icon" aria-hidden="true">
                <svg data-sidebar-icon="reports" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M4.5 19.5v-7h4v7h-4Zm5.5 0V5.5h4v14h-4Zm5.5 0v-10h4v10h-4Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="sidebar-link-label">Reports</span>
        </a>

        <a class="sidebar-link {{ request()->routeIs('staff.notifications') ? 'active' : '' }}" href="{{ route('staff.notifications') }}" title="Notifications">
            <span class="sidebar-icon" aria-hidden="true">
                <svg data-sidebar-icon="notifications" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M18 9.75a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M9.75 21h4.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                </svg>
            </span>
            <span class="sidebar-link-label">Notifications</span>
            @if ($sidebarUnreadNotificationCount > 0)
                <span class="sidebar-notification-badge sidebar-notification-badge--blue" aria-label="{{ $sidebarUnreadNotificationCount }} unread notifications">{{ $sidebarUnreadNotificationCount > 9 ? '9+' : $sidebarUnreadNotificationCount }}</span>
            @endif
        </a>

        @unless (auth()->user()->isAdmin())
            <a class="sidebar-link {{ request()->routeIs('staff.profile') ? 'active' : '' }}" href="{{ route('staff.profile') }}" title="Profile">
                <span class="sidebar-icon" aria-hidden="true">
                    <svg data-sidebar-icon="profile" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7 8a7 7 0 0 0-14 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="sidebar-link-label">Profile</span>
            </a>
        @endunless

        @if (auth()->user()->isAdmin())
            <div class="sidebar-admin-navigation">
                <span class="sidebar-section-label sidebar-link-label">Administration</span>
                <div class="sidebar-admin-navigation-links">

            <a class="sidebar-link {{ request()->routeIs('admin.knowledge-base*') ? 'active' : '' }}" href="{{ route('admin.knowledge-base') }}" title="Knowledge Base">
                <span class="sidebar-icon" aria-hidden="true">
                    <svg data-sidebar-icon="knowledge-base" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 7.5c-1.4-1.1-3.2-1.6-5.2-1.6-1 0-2 .1-2.8.4v12.1c.9-.3 1.8-.4 2.8-.4 2 0 3.8.5 5.2 1.6m0-12.1c1.4-1.1 3.2-1.6 5.2-1.6 1 0 2 .1 2.8.4v12.1c-.9-.3-1.8-.4-2.8-.4-2 0-3.8.5-5.2 1.6m0-12.1v12.1" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="sidebar-link-label">Knowledge Base</span>
            </a>

            <div class="sidebar-dropdown {{ request()->routeIs('admin.users*') ? 'is-open' : '' }}">
                <div class="sidebar-dropdown-summary">
                    <a class="sidebar-dropdown-page-link" href="{{ route('admin.users') }}" title="User Access">
                        <span class="sidebar-icon" aria-hidden="true">♙</span>
                        <span class="sidebar-dropdown-label">User Access</span>
                    </a>
                    <button class="sidebar-dropdown-toggle" type="button" aria-label="Toggle User Access submenu" aria-controls="user-access-submenu" aria-expanded="{{ request()->routeIs('admin.users*') ? 'true' : 'false' }}" data-sidebar-dropdown-toggle>
                        <svg class="sidebar-dropdown-chevron" aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m7 8 3 3 3-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
                <div class="sidebar-dropdown-links" id="user-access-submenu">
                    <a class="sidebar-dropdown-link {{ request()->is('admin/users') && request()->getRequestUri() === '/admin/users' ? 'active' : '' }}" href="{{ route('admin.users').'#new-staff' }}" title="New Staff"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="8" cy="6" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M2.8 16c.4-2.7 2.2-4.2 5.2-4.2 1.2 0 2.2.3 3 .8M15.5 10.5v6m-3-3h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span><span>New Staff</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.users', ['status' => 'active']).'#active-staff' }}" title="Active Staff"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="8" cy="6" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M2.8 16c.4-2.7 2.2-4.2 5.2-4.2 1.8 0 3.2.6 4.1 1.8m1.4-.9 1.5 1.5 2.7-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Active Staff</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.users', ['status' => 'inactive']).'#inactive-staff' }}" title="Inactive Staff"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="8" cy="6" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M2.8 16c.4-2.7 2.2-4.2 5.2-4.2 1.8 0 3.2.6 4.1 1.8m1.4-1.6 4 4m0-4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span><span>Inactive Staff</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.users').'#pending-staff' }}" title="Pending Staff"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Pending Staff</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.users').'#pending-staff' }}" title="Pending Applications"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><rect x="2.5" y="4" width="15" height="12" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="m3.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Pending Applications</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.users').'#blocked-registration-emails' }}" title="Blocked Registration Emails"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.5"/><path d="m5 5 10 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg></span><span>Blocked Registration Emails</span></a>
                </div>
            </div>

            <a class="sidebar-link {{ request()->routeIs('admin.moderation*') ? 'active' : '' }}" href="{{ route('admin.moderation') }}" title="Client Moderation">
                <span class="sidebar-icon" aria-hidden="true">⚑</span>
                <span class="sidebar-link-label">Client Moderation</span>
                @if ($sidebarPendingReportCount > 0)
                    <span class="sidebar-notification-badge sidebar-notification-badge--blue" aria-label="{{ $sidebarPendingReportCount }} pending reports">{{ $sidebarPendingReportCount > 9 ? '9+' : $sidebarPendingReportCount }}</span>
                @endif
            </a>

            <div class="sidebar-dropdown {{ request()->routeIs('admin.sla-settings*') ? 'is-open' : '' }}">
                <div class="sidebar-dropdown-summary">
                    <a class="sidebar-dropdown-page-link" href="{{ route('admin.sla-settings') }}" title="Tools">
                        <span class="sidebar-icon" aria-hidden="true">◷</span>
                        <span class="sidebar-dropdown-label">Tools</span>
                    </a>
                    <button class="sidebar-dropdown-toggle" type="button" aria-label="Toggle Tools submenu" aria-controls="tools-submenu" aria-expanded="{{ request()->routeIs('admin.sla-settings*') ? 'true' : 'false' }}" data-sidebar-dropdown-toggle>
                        <svg class="sidebar-dropdown-chevron" aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m7 8 3 3 3-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
                <div class="sidebar-dropdown-links" id="tools-submenu">
                    <a class="sidebar-dropdown-link" href="{{ route('admin.sla-settings').'#sla-targets' }}" title="SLA"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>SLA</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.sla-settings').'#departments' }}" title="Department"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M3 17V5l7-2 7 2v12M1.5 17h17M6 7h1m6 0h1M6 10h1m6 0h1M8 17v-4h4v4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Department</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.sla-settings').'#categories' }}" title="Category"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M3 4h14v3H3zM3 9h14v3H3zM3 14h9v3H3z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg></span><span>Category</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.sla-settings').'#priority-rules' }}" title="Priority"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M10 3v8m0 3v.2M3.9 16.5h12.2a1.2 1.2 0 0 0 1-1.8L11 3.8a1.2 1.2 0 0 0-2 0L2.9 14.7a1.2 1.2 0 0 0 1 1.8Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Priority</span></a>
                </div>
            </div>

            <a class="sidebar-link {{ request()->routeIs('admin.audit-logs') ? 'active' : '' }}" href="{{ route('admin.audit-logs') }}" title="Audit Logs">
                <span class="sidebar-icon" aria-hidden="true">
                    <svg data-sidebar-icon="audit-logs" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7 4.75h8.5L19 8.2v11.05H7V4.75Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                        <path d="M15 5v3.5h3.5M10 12h6m-6 3.5h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M4.5 7.5v13h12" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="sidebar-link-label">Audit Logs</span>
            </a>

            <div class="sidebar-dropdown {{ request()->routeIs('admin.system-settings*') ? 'is-open' : '' }}">
                <div class="sidebar-dropdown-summary">
                    <a class="sidebar-dropdown-page-link" href="{{ route('admin.system-settings') }}" title="System Settings">
                        <span class="sidebar-icon" aria-hidden="true">⚙</span>
                        <span class="sidebar-dropdown-label">System Settings</span>
                    </a>
                    <button class="sidebar-dropdown-toggle" type="button" aria-label="Toggle System Settings submenu" aria-controls="system-settings-submenu" aria-expanded="{{ request()->routeIs('admin.system-settings*') ? 'true' : 'false' }}" data-sidebar-dropdown-toggle>
                        <svg class="sidebar-dropdown-chevron" aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m7 8 3 3 3-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
                <div class="sidebar-dropdown-links" id="system-settings-submenu">
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#availability' }}" title="Availability" data-system-settings-link="availability"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M3 10a7 7 0 1 1 2.1 5M3 14v-4h4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Availability</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#service-hours' }}" title="Service Hours" data-system-settings-link="service-hours"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Service Hours</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#email-delivery' }}" title="Email Delivery" data-system-settings-link="email-delivery"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><rect x="2.5" y="4" width="15" height="12" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="m3.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Email Delivery</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#bot-protection' }}" title="Bot Protection" data-system-settings-link="bot-protection"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M10 2.5 16 5v4.7c0 3.6-2.3 6.3-6 7.8-3.7-1.5-6-4.2-6-7.8V5l6-2.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m7.5 9.5 1.7 1.7 3.5-3.7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Bot Protection</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#ticket-retention' }}" title="Ticket Retention" data-system-settings-link="ticket-retention"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M4 5.5h12v11H4zM7 5.5V3h6v2.5M7 9h6m-6 3h6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Ticket Retention</span></a>
                    <a class="sidebar-dropdown-link" href="{{ route('admin.system-settings').'#operations-maintenance' }}" title="Operations and Maintenance" data-system-settings-link="operations-maintenance"><span class="sidebar-dropdown-link-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><ellipse cx="10" cy="4.5" rx="6.5" ry="2.5" stroke="currentColor" stroke-width="1.5"/><path d="M3.5 4.5v5c0 1.4 2.9 2.5 6.5 2.5m6.5-7.5v3M3.5 9.5v5c0 1.4 2.9 2.5 6.5 2.5m6.5-7.5v3m-6.5-1v5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Operations &amp; Maintenance</span></a>
                </div>
                </div>
            </div>
            </div>
        @elseif (auth()->user()->can('manage-user-access'))
            <div class="sidebar-admin-navigation">
                <span class="sidebar-section-label sidebar-link-label">Administration</span>
                <div class="sidebar-admin-navigation-links">

                    <a class="sidebar-link {{ request()->routeIs('admin.users*') ? 'active' : '' }}" href="{{ route('admin.users') }}" title="User Access">
                        <span class="sidebar-icon" aria-hidden="true">♙</span>
                        <span class="sidebar-link-label">User Access</span>
                        @if ($sidebarPendingStaffApplicationCount > 0)
                            <span class="sidebar-notification-badge sidebar-notification-badge--blue" aria-label="{{ $sidebarPendingStaffApplicationCount }} pending staff applications">{{ $sidebarPendingStaffApplicationCount > 9 ? '9+' : $sidebarPendingStaffApplicationCount }}</span>
                        @endif
                    </a>
                </div>
            </div>
        @endif
    </nav>

    <div class="sidebar-footer">
        <div class="user-mini">
            <a class="user-mini-profile {{ request()->routeIs('staff.profile') ? 'active' : '' }}" href="{{ route('staff.profile') }}" aria-label="View {{ auth()->user()->displayName() }}'s profile" title="Profile">
                <span class="user-mini-avatar">
                    @if (auth()->user()->profile_photo_path)
                        <img class="profile-photo-image" src="{{ route('public-images.show', ['path' => auth()->user()->profile_photo_path]) }}" alt="">
                    @else
                        <span aria-hidden="true">{{ strtoupper(substr(auth()->user()->displayName(), 0, 1)) }}</span>
                    @endif
                </span>
                <span class="user-mini-details">
                    <strong>{{ auth()->user()->displayName() }}</strong>
                    <small>{{ auth()->user()->isAdmin() ? 'Admin Account' : 'Staff Account' }}</small>
                </span>
            </a>
            <form class="sidebar-logout" action="{{ route('logout') }}" method="post" data-confirm-logout>
                @csrf
                <button type="submit" aria-label="Log out" title="Log out">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M13.5 4.5h4A1.5 1.5 0 0 1 19 6v12a1.5 1.5 0 0 1-1.5 1.5h-4M10 8l4 4-4 4m4-4H4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span class="sidebar-logout-label">Log out</span>
                </button>
            </form>
        </div>
    </div>
</aside>