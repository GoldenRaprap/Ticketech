<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Staff Workspace') | Ticketech</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ticketech-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="staff-shell sidebar-collapsed" data-staff-shell>
    @include('partials.staff-sidebar')
    <button class="staff-sidebar-backdrop" type="button" aria-label="Close navigation" data-sidebar-close tabindex="-1"></button>
    <div class="staff-main">
        @php
            $workspaceUser = auth()->user();
            $workspaceRole = $workspaceUser->isAdmin()
                ? 'Super Admin'
                : ($workspaceUser->isDepartmentAdmin() ? 'Department Admin' : 'Staff');
            $workspaceDepartment = $workspaceUser->isAdmin()
                ? 'All departments'
                : ($workspaceUser->department?->name ?? 'No department assigned');
        @endphp
        <header class="staff-header">
            <div class="staff-header-left">
                <button class="menu-toggle" type="button" aria-label="Open navigation" aria-controls="staff-sidebar" aria-expanded="false" data-sidebar-toggle>
                    <svg data-sidebar-toggle-icon="menu" aria-hidden="true" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                    <svg data-sidebar-toggle-icon="arrow" aria-hidden="true" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 3.75h12A2.25 2.25 0 0 1 20.25 6v12A2.25 2.25 0 0 1 18 20.25H6A2.25 2.25 0 0 1 3.75 18V6A2.25 2.25 0 0 1 6 3.75Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                        <path d="M9.5 4v16.25m6.75-11.5-3 3 3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <img class="staff-header-logo" src="{{ asset('images/Philippine_Christian_University_logo.png') }}" alt="">
                <div class="staff-header-copy">
                    <div class="staff-header-title">@yield('heading', auth()->user()->isAdmin() ? 'Admin Console' : 'Staff Workspace')</div>
                    <div class="staff-header-context">{{ $workspaceRole }} · {{ $workspaceDepartment }}</div>
                </div>
            </div>
            <div class="staff-badge-row">
                <a class="primary-button" href="{{ route('staff.tickets.create') }}">New Tickets</a>
            </div>
        </header>
        <main class="staff-content">@yield('content')</main>
    </div>
</body>
</html>