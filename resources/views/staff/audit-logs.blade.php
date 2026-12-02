@extends('layouts.staff')
@section('title', 'Audit Logs')
@section('heading', 'Audit Logs')
@section('content')
<div class="admin-console-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-page-eyebrow">ADMINISTRATION / ACCOUNTABILITY</span>
            <h1>Audit logs</h1>
            <p>Review staff and administrator sign-ins, page access, account changes, and ticket or system actions.</p>
        </div>
        <span class="admin-page-context"><span aria-hidden="true">●</span> Recorded activity</span>
    </header>

    <section class="admin-console-card admin-audit-card">
        <header class="admin-console-card-heading">
            <div><span class="admin-page-eyebrow">ACTIVITY REGISTER</span><h2>System events</h2><p>Filter recorded events by date, user, route, target, or network address.</p></div>
            <span class="admin-readonly-badge">{{ $events->total() }} matching events</span>
        </header>

        <form class="admin-console-toolbar admin-audit-toolbar" action="{{ route('admin.audit-logs') }}" method="get" data-auto-submit-on-change>
            <label class="admin-search-field">
                <span class="visually-hidden">Search activity</span>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.3" stroke="currentColor" stroke-width="1.7"/><path d="m15.5 15.5 4.2 4.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search activity, target, or route" aria-label="Search activity">
            </label>
            <fieldset class="admin-audit-date-range">
                <legend>Date range</legend>
                <label class="admin-filter-field">
                    <span>Start date</span>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
                </label>
                <label class="admin-filter-field">
                    <span>End date</span>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
                </label>
            </fieldset>
            <label class="admin-filter-field">
                <span class="visually-hidden">Filter by user</span>
                <select name="actor" aria-label="Filter by user">
                    <option value="">All users</option>
                    @foreach ($actors as $actor)
                        <option value="{{ $actor->id }}" @selected((string) ($filters['actor'] ?? '') === (string) $actor->id)>{{ $actor->displayName() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span class="visually-hidden">Filter by event type</span>
                <select name="event" aria-label="Filter by event type">
                    <option value="">All event types</option>
                    @foreach ($eventTypes as $eventType)
                        <option value="{{ $eventType }}" @selected(($filters['event'] ?? '') === $eventType)>{{ \Illuminate\Support\Str::headline($eventType) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span class="visually-hidden">Filter by outcome</span>
                <select name="outcome" aria-label="Filter by outcome">
                    <option value="">All outcomes</option>
                    @foreach (['completed', 'redirected', 'failed', 'exception'] as $outcome)
                        <option value="{{ $outcome }}" @selected(($filters['outcome'] ?? '') === $outcome)>{{ \Illuminate\Support\Str::headline($outcome) }}</option>
                    @endforeach
                </select>
            </label>
            <a class="admin-console-button admin-console-button--export" href="{{ route('admin.audit-logs.export', $filters) }}">Export Excel (.xlsx)</a>
            @if ($filters !== [])
                <a class="admin-console-clear" href="{{ route('admin.audit-logs') }}">Clear</a>
            @endif
        </form>

        <div class="admin-table-wrap">
            <table class="admin-console-table admin-audit-table">
                <thead><tr><th>Date and time</th><th>Actor</th><th>Event</th><th>Target</th><th>Request</th><th>IP address</th><th>Details</th></tr></thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr>
                            <td><time datetime="{{ $event->created_at->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">{{ $event->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y') }}<small>{{ $event->created_at->copy()->timezone(config('app.display_timezone'))->format('g:i A') }}</small></time></td>
                            @php($actorName = $event->actor?->name ?? $event->actor_name ?? 'Requester')
                            <td><span class="admin-audit-actor"><span>{{ strtoupper(substr($actorName, 0, 1)) }}</span>{{ $actorName }}</span></td>
                            <td><span class="admin-audit-event">{{ \Illuminate\Support\Str::headline($event->event) }}</span></td>
                            <td>
                                @if ($event->ticket)
                                    <a class="admin-audit-ticket" href="{{ route('staff.ticket-detail', $event->ticket) }}">{{ $event->ticket->ticket_number }}</a>
                                    <small>{{ $event->ticket->subject }}</small>
                                @elseif ($event->subject_name)
                                    <span>{{ $event->subject_name }}</span>
                                    <small>{{ $event->subject_type }}{{ $event->subject_id ? ' #'.$event->subject_id : '' }}</small>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <span>{{ $event->request_method ?? '—' }}</span>
                                <small>{{ $event->route_name ?? 'Ticket event' }}</small>
                            </td>
                            <td>
                                <span>{{ $event->ip_address ?? '—' }}</span>
                                @if ($event->user_agent)
                                    <small title="{{ $event->user_agent }}">Browser details available</small>
                                @endif
                            </td>
                            <td class="admin-audit-description">
                                {{ $event->description }}
                                <details class="admin-audit-details">
                                    <summary>View audit details</summary>
                                    <dl>
                                        <dt>Event key</dt><dd>{{ $event->event }}</dd>
                                        <dt>Subject</dt><dd>{{ $event->subject_name ?? '—' }}</dd>
                                        <dt>Subject type</dt><dd>{{ $event->subject_type ?? '—' }}{{ $event->subject_id ? ' #'.$event->subject_id : '' }}</dd>
                                        <dt>Route</dt><dd>{{ $event->route_name ?? '—' }}</dd>
                                        <dt>Request</dt><dd>{{ $event->request_method ?? '—' }}{{ isset($event->properties['response_status']) ? ' · HTTP '.$event->properties['response_status'] : '' }}</dd>
                                        <dt>Outcome</dt><dd>{{ isset($event->properties['outcome']) ? \Illuminate\Support\Str::headline($event->properties['outcome']) : '—' }}</dd>
                                        <dt>User agent</dt><dd>{{ $event->user_agent ?: '—' }}</dd>
                                        @if (! empty($event->properties))
                                            <dt>Recorded properties</dt>
                                            <dd><pre>{{ json_encode($event->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></dd>
                                        @endif
                                    </dl>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="admin-audit-empty"><span aria-hidden="true">⌕</span><strong>No matching activity</strong><small>Try another search term or clear the filters.</small></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="admin-console-card-footer"><span>Showing {{ $events->count() }} of {{ $events->total() }} events</span>{{ $events->links() }}</footer>
    </section>
</div>
@endsection
