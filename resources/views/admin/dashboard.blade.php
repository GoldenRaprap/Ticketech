@extends('layouts.staff')
@section('title', 'Admin Console')
@section('heading', 'Admin Console')
@section('content')
<div class="admin-dashboard">
    <header class="admin-intro">
        <div>
            <p class="admin-eyebrow">SYSTEM ADMINISTRATION</p>
            <h1>Overview</h1>
        </div>
        <span class="admin-status"><span></span> System overview</span>
    </header>

    <section class="admin-stat-grid" aria-label="System totals">
        <article class="stat-card stat-card--dashboard">
            <div class="stat-head"><span>All Tickets</span><span class="mini-indicator">▤</span></div>
            <strong>{{ $ticketCount }}</strong>
        </article>
        <article class="stat-card stat-card--dashboard">
            <div class="stat-head"><span>Open Tickets</span><span class="mini-indicator">◷</span></div>
            <strong>{{ $openTicketCount }}</strong>
        </article>
        <article class="stat-card stat-card--dashboard">
            <div class="stat-head"><span>Helpdesk Staff</span><span class="mini-indicator">◌</span></div>
            <strong>{{ $staffCount }}</strong>
        </article>
        <article class="stat-card stat-card--dashboard">
            <div class="stat-head"><span>Requesters</span><span class="mini-indicator">◎</span></div>
            <strong>{{ $requesterCount }}</strong>
        </article>
    </section>

    <div class="admin-management-layout">
        <section class="panel admin-controls-panel">
            <div class="panel-header-row">
                <div>
                    <p class="admin-eyebrow">ACCESS AND CONFIGURATION</p>
                    <h2>Administration</h2>
                </div>
            </div>

            <div class="admin-control-grid">
                <a class="admin-control-link" href="{{ route('admin.users') }}">
                    <span class="admin-control-icon">◌</span>
                    <span><strong>User access</strong><small>Manage staff and requester accounts</small></span>
                    <span class="admin-control-arrow">→</span>
                </a>
                <a class="admin-control-link" href="{{ route('admin.moderation') }}">
                    <span class="admin-control-icon">⚑</span>
                    <span><strong>Client moderation</strong><small>Review reports, warnings, and blocked emails</small></span>
                    <span class="admin-control-arrow">→</span>
                </a>
                <a class="admin-control-link" href="{{ route('admin.sla-settings') }}">
                    <span class="admin-control-icon">◷</span>
                    <span><strong>Ticket Options</strong><small>Set service targets and manage departments and categories</small></span>
                    <span class="admin-control-arrow">→</span>
                </a>
                <a class="admin-control-link" href="{{ route('admin.audit-logs') }}">
                    <span class="admin-control-icon">▦</span>
                    <span><strong>Audit logs</strong><small>Review administrative activity</small></span>
                    <span class="admin-control-arrow">→</span>
                </a>
                <a class="admin-control-link" href="{{ route('admin.system-settings') }}">
                    <span class="admin-control-icon">⚙</span>
                    <span><strong>System settings</strong><small>Configure the helpdesk</small></span>
                    <span class="admin-control-arrow">→</span>
                </a>
            </div>
        </section>

        <aside class="panel admin-operations-panel">
            <div class="panel-header-row"><h2>Operations</h2></div>
            <p>Ticket handling remains available in the staff workspace.</p>
            <a class="admin-operations-link" href="{{ route('staff.tickets') }}">Open ticket queue <span>→</span></a>
            <a class="admin-operations-link" href="{{ route('staff.reports') }}">View service reports <span>→</span></a>
        </aside>
    </div>

    <section class="panel admin-operations-health" aria-label="Operations health">
        <div class="panel-header-row">
            <div>
                <p class="admin-eyebrow">MAINTENANCE AND RELIABILITY</p>
                <h2>Operations health</h2>
            </div>
        </div>
        <div class="admin-stat-grid">
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Database</span><span class="mini-indicator">{{ $operationsHealth['database']['healthy'] ? '✓' : '!' }}</span></div>
                <strong class="operations-health-value">{{ $operationsHealth['database']['healthy'] ? 'Healthy' : 'Needs attention' }}</strong>
                <small>{{ $operationsHealth['database']['pending_migrations'] }} pending migration(s)</small>
            </article>
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Queue</span><span class="mini-indicator">◷</span></div>
                <strong class="operations-health-value"><span>{{ $operationsHealth['queue']['pending'] }}</span> pending</strong>
                <small>{{ $operationsHealth['queue']['failed'] }} failed job(s)</small>
                <a class="admin-security-audit-link" href="{{ route('admin.system-settings').'#failed-queue-jobs' }}">Manage failed jobs <span aria-hidden="true">→</span></a>
            </article>
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Disk</span><span class="mini-indicator">▤</span></div>
                <strong class="operations-health-value">{{ $operationsHealth['disk']['usage_percent'] }}% used</strong>
                <small>{{ round($operationsHealth['disk']['free_bytes'] / 1073741824, 1) }} GB free</small>
            </article>
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Application log</span><span class="mini-indicator">▦</span></div>
                <strong class="operations-health-value"><span>{{ $operationsHealth['log']['recent_errors'] }}</span> errors</strong>
                <small>{{ round($operationsHealth['log']['size_bytes'] / 1048576, 1) }} MB log size</small>
                @if ($operationsHealth['log']['size_bytes'] > 0)
                    <a class="admin-security-audit-link" href="{{ route('admin.system-settings.application-log.download') }}">Download application log <span aria-hidden="true">→</span></a>
                @endif
            </article>
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Security (24h)</span><span class="mini-indicator">⚑</span></div>
                <strong class="operations-health-value"><span>{{ $operationsHealth['security']['failed_logins_24h'] }}</span> failed sign-ins</strong>
                <small>{{ $operationsHealth['security']['security_changes_24h'] }} access or security change(s)</small>
                <a class="admin-security-audit-link" href="{{ route('admin.audit-logs', ['event' => 'login_failed']) }}">Review failed sign-ins in Audit Logs <span aria-hidden="true">→</span></a>
            </article>
            <article class="stat-card stat-card--dashboard">
                <div class="stat-head"><span>Database backup</span><span class="mini-indicator">{{ $operationsHealth['backup']['available'] ? '✓' : '!' }}</span></div>
                <strong class="operations-health-value">{{ $operationsHealth['backup']['available'] ? 'Available' : 'Not available' }}</strong>
                <small>{{ $operationsHealth['backup']['last_run'] ? \Illuminate\Support\Carbon::parse($operationsHealth['backup']['last_run'])->timezone('Asia/Manila')->format('M j, Y g:i A') : 'No backup created yet' }}</small>
                @if ($operationsHealth['backup']['available'])
                    <a class="admin-security-audit-link" href="{{ route('admin.system-settings.operations-backup.download') }}">Download latest backup <span aria-hidden="true">→</span></a>
                @endif
            </article>
        </div>
    </section>
</div>
@endsection
