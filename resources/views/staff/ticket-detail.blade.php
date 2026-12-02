@extends('layouts.staff')
@section('title', $ticket->ticket_number)
@section('content')
<div class="workspace-page ticket-detail-page">
    <nav class="ticket-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('staff.tickets') }}">Tickets</a><span aria-hidden="true">/</span><span aria-current="page">{{ $ticket->ticket_number }}</span>
    </nav>

    @if (session('status'))
        <div class="workspace-alert workspace-alert--success" role="status">{{ session('status') }}</div>
    @endif

    <header class="ticket-detail-heading">
        <div class="ticket-detail-title">
            <div class="ticket-heading-meta">
                <span class="ticket-number-tag"><span>Ticket number</span><strong>{{ $ticket->ticket_number }}</strong></span>
                <span class="status-pill status-pill--{{ strtolower(str_replace(' ', '-', $ticket->status)) }}">{{ $ticket->status }}</span>
                <span class="priority-pill priority-pill--{{ strtolower($ticket->priority) }}">{{ $ticket->priority }} priority</span>
                @if ($isSlaBreached)
                    <span class="priority-pill priority-pill--urgent">SLA breached</span>
                @endif
            </div>
            <h1>{{ $ticket->subject }}</h1>
            <p><span class="requester-avatar requester-avatar--small" aria-hidden="true">{{ strtoupper(substr($ticket->requester_name, 0, 1)) }}</span> Submitted by <strong>{{ $ticket->requester_name }}</strong><span class="detail-separator">·</span><time datetime="{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('F j, Y \a\t g:i A') }}</time></p>
        </div>
        <a class="workspace-button workspace-button--secondary" href="{{ route('staff.tickets') }}"><span aria-hidden="true">←</span> Back to tickets</a>
    </header>

    @if ($isCrossDepartmentView)
        <div class="workspace-alert workspace-alert--info" role="status">
            Read-only view: this ticket belongs to {{ $ticket->department?->name ?? 'another department' }}. You can review it, but only that department’s staff can update or assign it.
        </div>
    @endif

    @if ($canWorkTicket && $isSlaAtRisk)
        <div class="workspace-alert workspace-alert--info" role="status">
            <strong>SLA rescue alert · risk score {{ $ticket->sla_risk_score }}/100</strong>
            <p>This ticket is at risk of missing its resolution target.</p>
            <ul>
                @foreach ($slaRiskReasons as $reason)
                    <li>{{ $reason }}</li>
                @endforeach
            </ul>
            @if ($suggestedHandoff)
                <p><strong>Suggested handoff:</strong> {{ $suggestedHandoff->displayName() }} has a lower active workload. This is a recommendation only; the assignment has not changed.</p>
            @endif
        </div>
    @endif

    @if ($canWorkTicket && in_array($automatedTriageStatus, ['needs_department', 'needs_staff_assignment'], true))
        <div class="workspace-alert workspace-alert--info" role="status">
            @if ($automatedTriageStatus === 'needs_department')
                Automated triage could not select an active department. Please route this ticket to the right department.
            @else
                Automated triage routed this ticket to {{ $ticket->department?->name }}, but no eligible staff were available. Please assign it to a team member.
            @endif
        </div>
    @endif

    @if ($canTransferTicket && $departments->isNotEmpty())
        <details class="workspace-card ticket-collapsible-card ticket-transfer-card" @if ($ticket->department_id === null || $errors->hasAny(['department_id', 'handoff_note'])) open @endif>
            <summary class="workspace-card-heading ticket-collapsible-heading"><div><span class="workspace-eyebrow">{{ $ticket->department_id === null ? 'Department triage' : 'Department handoff' }}</span><h2>{{ $ticket->department_id === null ? 'Assign department' : 'Transfer ticket' }}</h2></div><span class="ticket-collapsible-indicator" aria-hidden="true"></span></summary>
            <div class="ticket-collapsible-content">
                <p class="client-report-intro">{{ $ticket->department_id === null ? 'Choose the department responsible for this request.' : "The ticket will move to the receiving department's queue and become unassigned. Include completed checks, findings, and the next action needed." }}</p>
                <form action="{{ route('staff.ticket-transfer', $ticket) }}" method="post">
                    @csrf
                    <div class="ticket-property-fields">
                        <label class="workspace-field">
                            <span>{{ $ticket->department_id === null ? 'Responsible department' : 'Receiving department' }}</span>
                            <select name="department_id" required>
                                <option value="">Select a department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>{{ $department->name }}</option>
                                @endforeach
                            </select>
                            @error('department_id')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="workspace-field">
                            <span>Correct category (optional)</span>
                            <select name="category_id">
                                <option value="">Leave category for review</option>
                                @foreach ($routableCategories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>
                                        {{ $category->name }} — {{ $category->department->name }}
                                    </option>
                                @endforeach
                            </select>
                            <small>Choose a category mapped to the receiving department. Staff corrections help improve future triage suggestions.</small>
                            @error('category_id')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        @if ($ticket->department_id !== null)
                            <label class="workspace-field">
                                <span>Handoff note</span>
                                <textarea name="handoff_note" maxlength="5000" placeholder="Summarize the issue, work completed, findings, and what the receiving team should do next.">{{ old('handoff_note', $defaultHandoffNote) }}</textarea>
                                @error('handoff_note')<span class="form-field-error">{{ $message }}</span>@enderror
                            </label>
                        @endif
                    </div>
                    <button class="workspace-button workspace-button--secondary workspace-button--full" type="submit">{{ $ticket->department_id === null ? 'Assign department' : 'Transfer to department' }}</button>
                </form>
            </div>
        </details>
    @endif

    <div class="ticket-detail-layout">
        <div class="ticket-detail-main">
            <section class="workspace-card ticket-description-card">
                <div class="workspace-card-heading"><div><span class="workspace-eyebrow">Request details</span><h2>Problem description</h2></div><span class="ticket-updated-label">Submitted {{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</span></div>
                <div class="ticket-description-content"><p>{{ $ticket->description }}</p></div>
                @if ($ticket->attachments->isNotEmpty())
                    <div class="ticket-original-attachments">
                        <span class="ticket-message-attachment-label">Attachments sent with this request</span>
                        @include('partials.message-attachments', [
                            'attachments' => $ticket->attachments,
                            'previewRouteName' => 'staff.ticket-attachments.preview',
                            'staffView' => true,
                            'ticket' => $ticket,
                            'publicShareable' => true,
                        ])
                    </div>
                @endif
                <div class="ticket-detail-tags">
                    <span class="detail-tag">
                        <small>Requester email</small>
                        <strong>{{ $ticket->requester_email }}</strong>
                        <small>{{ $ticket->requesterEmailVerificationPending() ? 'Email verification pending' : ($ticket->requester_email_verified_at ? 'Email verified' : 'Legacy ticket — verification not requested') }}</small>
                    </span>
                    <span class="detail-tag"><small>Student or Employee ID</small><strong>{{ $ticket->student_id }}</strong></span>
                    <span class="detail-tag"><small>Department</small><strong>{{ $ticket->department?->name ?? 'Not available' }}</strong></span>
                    <span class="detail-tag"><small>Category</small><strong>{{ $ticket->category?->name ?? 'Not selected' }}</strong></span>
                    @if ($ticket->requester_phone)
                        <span class="detail-tag"><small>Phone number</small><strong>{{ $ticket->requester_phone }}</strong></span>
                    @endif
                </div>
            </section>

            <section class="workspace-card conversation-card">
                <div class="workspace-card-heading conversation-card-heading">
                    <div>
                        <span class="workspace-eyebrow">Ticket activity</span>
                        <h2>Conversation <span class="section-count">{{ $ticket->comments->count() }}</span></h2>
                        <p class="conversation-card-description">Replies are shared with the requester. Internal notes stay within the helpdesk.</p>
                    </div>
                    <span class="conversation-visibility-note"><span aria-hidden="true">●</span> Internal notes are staff-only</span>
                </div>
                <div class="workspace-alert workspace-alert--success conversation-new-reply" data-new-reply-notice role="status" hidden>
                    <span>A new reply has been added. Refresh this ticket to view the latest conversation.</span>
                    <button class="workspace-button workspace-button--secondary" type="button" data-refresh-ticket>Refresh ticket</button>
                </div>
                <div
                    class="conversation-list"
                    data-ticket-comment-check
                    data-updates-url="{{ route('staff.ticket-updates', $ticket) }}"
                    data-last-comment-id="{{ $ticket->comments->max('id') ?? 0 }}"
                >
                    @forelse ($ticket->comments as $comment)
                        <article class="conversation-entry {{ $comment->is_internal ? 'conversation-entry--internal' : ($comment->author?->isStaff() ? 'conversation-entry--staff' : 'conversation-entry--requester') }}">
                            <span class="conversation-avatar {{ $comment->author?->isStaff() ? 'conversation-avatar--staff' : '' }}" aria-hidden="true">{{ strtoupper(substr($comment->author_name, 0, 2)) }}</span>
                            <div class="conversation-entry-body">
                                <div class="conversation-entry-head">
                                    <strong>{{ $comment->author_name }}</strong>
                                    <span class="conversation-role">{{ $comment->is_internal ? 'Internal note' : ($comment->author?->isStaff() ? 'Public reply' : 'Requester reply') }}</span>
                                    <time datetime="{{ $comment->created_at->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">{{ $comment->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</time>
                                </div>
                                <p>{{ $comment->body }}</p>
                                @include('partials.message-attachments', [
                                    'attachments' => $comment->attachments,
                                    'previewRouteName' => 'staff.ticket-attachments.preview',
                                    'staffView' => true,
                                    'ticket' => $ticket,
                                    'publicShareable' => ! $comment->is_internal,
                                ])
                            </div>
                        </article>
                    @empty
                        <div class="workspace-empty-state workspace-empty-state--compact">
                            <strong>No replies yet</strong>
                            <p>{{ $canWorkTicket ? 'Add a reply or internal note to record progress.' : 'There are no replies to view yet.' }}</p>
                        </div>
                    @endforelse
                </div>
                @if ($canWorkTicket)
                    <form class="reply-composer" action="{{ route('staff.ticket-comments.store', $ticket) }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="conversation-composer-intro">
                        <strong>Reply to requester</strong>
                        <span>Use the checkbox to keep a note visible only to staff.</span>
                    </div>
                    <label for="ticket-reply">Add a reply or note</label>
                    @error('body')<span class="form-field-error">{{ $message }}</span>@enderror
                    <textarea id="ticket-reply" name="body" maxlength="5000" placeholder="Write a clear update..." required>{{ old('body') }}</textarea>
                    <div class="attachment-label message-attachment-input">
                        <div class="attachment-heading">
                            <span class="message-attachment-input-title">Attach files</span>
                            <small id="staff-reply-attachment-count" class="attachment-count" data-attachment-count aria-live="polite"><span>0</span> / 5 files selected</small>
                        </div>
                        <label class="attachment-box" for="staff-reply-attachments">
                            <input id="staff-reply-attachments" name="attachment[]" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" multiple aria-describedby="staff-reply-attachment-help staff-reply-attachment-count staff-reply-attachment-limit staff-reply-attachment-list">
                            <span class="attachment-inner"><span class="attachment-icon">+</span><span>Choose files or drop them here</span></span>
                        </label>
                        <small id="staff-reply-attachment-help" class="attachment-help">Attach up to 5 files per message. PDF, JPG, PNG, DOC, or DOCX; each file up to 5 MB.</small>
                        <small id="staff-reply-attachment-limit" class="attachment-limit-message" data-attachment-limit-message role="status" hidden></small>
                        <ul id="staff-reply-attachment-list" class="attachment-list" data-attachment-list aria-live="polite" aria-relevant="additions removals"></ul>
                        @foreach ($errors->getMessages() as $field => $messages)
                            @if ($field === 'attachment' || str_starts_with($field, 'attachment.'))
                                @foreach ($messages as $message)
                                    <span class="form-field-error">{{ $message }}</span>
                                @endforeach
                            @endif
                        @endforeach
                    </div>
                    <div class="reply-composer-footer">
                        <label class="internal-note-toggle"><input type="checkbox" name="is_internal" value="1" @checked(old('is_internal'))> Add as an internal note</label>
                        <button class="workspace-button workspace-button--primary" type="submit">Add comment <span aria-hidden="true">→</span></button>
                    </div>
                    </form>
                @endif
            </section>
            @include('partials.image-preview-dialog')

            <section class="workspace-card ticket-timeline-card ticket-timeline-card--main">
                <div class="workspace-card-heading"><div><span class="workspace-eyebrow">History</span><h2>Ticket activity</h2></div></div>
                <ol class="ticket-timeline">
                    @forelse ($ticket->events as $event)
                        <li><span class="timeline-marker" aria-hidden="true"></span><div><strong>{{ $event->description }}</strong><small>{{ $event->actor?->name ?? $event->actor_name ?? 'Requester' }} · {{ $event->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</small></div></li>
                    @empty
                        <li><span class="timeline-marker" aria-hidden="true"></span><div><strong>Ticket received</strong><small>{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</small></div></li>
                    @endforelse
                </ol>
            </section>
        </div>

        <aside class="ticket-detail-sidebar">
            @if ($canWorkTicket)
                <section class="workspace-card ticket-management-card">
                <div class="workspace-card-heading"><div><span class="workspace-eyebrow">Manage request</span><h2>Ticket properties</h2></div></div>
                <form action="{{ route('staff.ticket-update', $ticket) }}" method="post">
                    @csrf
                    @method('put')
                    <div class="ticket-property-fields">
                        <label class="workspace-field"><span>Status</span><select name="status" required>
                            @foreach (in_array($ticket->status, ['Resolved', 'Closed'], true) ? ['Resolved', 'Closed'] : ['New', 'Assigned', 'In Progress', 'Waiting for User', 'On Hold', 'Resolved', 'Closed'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $ticket->status) === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                            @error('status')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="workspace-field">
                            <span>Priority</span>
                            <select name="priority">
                                @foreach (['Urgent', 'High', 'Medium', 'Low'] as $priority)
                                    <option value="{{ $priority }}" @selected(old('priority', $ticket->priority) === $priority)>{{ $priority }}</option>
                                @endforeach
                            </select>
                            @error('priority')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        @if ($canWorkTicket && $ticket->department_id !== null && ! in_array($ticket->status, ['Resolved', 'Closed'], true))
                            <label class="workspace-field">
                                <span>Category</span>
                                <select name="category_id">
                                    <option value="">Unclassified</option>
                                    @foreach ($categories->where('department_id', $ticket->department_id) as $category)
                                        <option value="{{ $category->id }}" @selected((string) old('category_id', $ticket->category_id) === (string) $category->id)>
                                            {{ $category->name }}{{ $category->is_active ? '' : ' (inactive)' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('category_id')<span class="form-field-error">{{ $message }}</span>@enderror
                            </label>
                        @endif
                        @if ($canChangeAssignment)
                            <label class="workspace-field">
                                <span>{{ $canManageTickets ? 'Assigned to' : ($ticket->assigned_to_user_id === null ? 'Take ticket' : 'Endorse to') }}</span>
                                <select name="assigned_to_user_id">
                                    <option value="">Unassigned</option>
                                    @foreach ($staffUsers as $staffUser)
                                        <option value="{{ $staffUser->id }}" @selected((string) old('assigned_to_user_id', $ticket->assigned_to_user_id) === (string) $staffUser->id)>{{ $staffUser->id === auth()->id() && $ticket->assigned_to_user_id === null ? 'Take this ticket' : $staffUser->displayName() }}{{ $staffUser->isDepartmentAdmin() ? ' (Department admin)' : '' }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @else
                            <p class="workspace-field"><span>Only the assigned staff member or a department admin can change this assignment.</span></p>
                        @endif
                    </div>
                    <button class="workspace-button workspace-button--primary workspace-button--full" type="submit">Save changes</button>
                </form>
                </section>
            @else
                <section class="workspace-card ticket-management-card" aria-label="Read-only ticket properties">
                    <div class="workspace-card-heading"><div><span class="workspace-eyebrow">Read-only</span><h2>Ticket properties</h2></div></div>
                    <div class="ticket-property-fields">
                        <p class="workspace-field"><span>Status</span><strong>{{ $ticket->status }}</strong></p>
                        <p class="workspace-field"><span>Priority</span><strong>{{ $ticket->priority }}</strong></p>
                        <p class="workspace-field"><span>Assigned to</span><strong>{{ $ticket->assignedTo?->name ?? 'Unassigned' }}</strong></p>
                    </div>
                </section>
            @endif

            <section class="workspace-card assignment-card">
                <div class="workspace-card-heading"><div><span class="workspace-eyebrow">Ownership</span><h2>Assignment</h2></div></div>
                @if ($ticket->assignedTo)
                    <div class="assignee-row"><span class="conversation-avatar conversation-avatar--staff" aria-hidden="true">{{ strtoupper(substr($ticket->assignedTo->name, 0, 2)) }}</span><div><strong>{{ $ticket->assignedTo->name }}</strong><span>Primary assignee</span></div></div>
                @else
                    <div class="ticket-no-attachments"><span aria-hidden="true">○</span><span>This ticket is currently unassigned.</span></div>
                @endif
                <div class="ticket-assignment-meta"><span>Created</span><strong>{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y') }}</strong></div>
                @if ($ticket->assigned_at)
                    <div class="ticket-assignment-meta"><span>Assigned</span><strong>{{ $ticket->assigned_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y') }}</strong></div>
                @endif
            </section>

            <details class="workspace-card ticket-collapsible-card ticket-timing-card">
                <summary class="workspace-card-heading ticket-collapsible-heading"><div><span class="workspace-eyebrow">SERVICE TIMING</span><h2>Time tracking</h2></div><span class="ticket-collapsible-indicator" aria-hidden="true"></span></summary>
                <div class="ticket-collapsible-content">
                    <dl class="ticket-timing-list">
                        <div><dt>Time to first assignment</dt><dd>{{ $ticketTiming['first_assignment'] ?? 'Not assigned yet' }}</dd></div>
                        <div><dt>Time to resolution</dt><dd>{{ $ticketTiming['resolution'] ?? 'Not resolved yet' }}</dd></div>
                        <div>
                            <dt>First assignment SLA</dt>
                            <dd>
                                <span class="status-pill {{ $ticketTiming['first_assignment_sla']['class'] }}">{{ $ticketTiming['first_assignment_sla']['status'] }}</span>
                                <small>Target: {{ $ticketTiming['first_assignment_sla']['target'] }}</small>
                            </dd>
                        </div>
                        <div>
                            <dt>Resolution SLA</dt>
                            <dd>
                                <span class="status-pill {{ $ticketTiming['resolution_sla']['class'] }}">{{ $ticketTiming['resolution_sla']['status'] }}</span>
                                <small>Target: {{ $ticketTiming['resolution_sla']['target'] }}</small>
                            </dd>
                        </div>
                    </dl>
                    <p class="ticket-timing-note">Durations show calendar time. SLA checks use configured business hours and the current priority; first assignment is a proxy for first response because no separate response time is recorded.</p>
                </div>
            </details>

            @if ($canWorkTicket)
                <details class="workspace-card ticket-collapsible-card client-report-card" @if ($errors->has('reason') || $errors->has('details')) open @endif>
                    <summary class="workspace-card-heading ticket-collapsible-heading"><div><span class="workspace-eyebrow">CLIENT CONDUCT</span><h2>Report client</h2></div><span class="ticket-collapsible-indicator" aria-hidden="true"></span></summary>
                    <div class="ticket-collapsible-content">
                        <p class="client-report-intro">Client messages are automatically scanned for threats and abusive content. Possible matches create a report for administrator review. Use this form for other conduct concerns; no warning or block is applied automatically.</p>
                        @forelse ($ticket->misuseReports as $report)
                            <div class="client-report-history">
                                <strong>{{ str($report->reason)->replace('_', ' ')->title() }}</strong>
                                <span>{{ ucfirst($report->status) }}{{ $report->action ? ' · '.ucfirst($report->action) : '' }}</span>
                                <small>Reported by {{ $report->reporter?->name ?? 'Automated screening' }} · {{ $report->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y') }}</small>
                            </div>
                        @empty
                            <p class="client-report-empty">No reports have been submitted for this ticket.</p>
                        @endforelse
                        <form class="client-report-form" action="{{ route('staff.ticket-misuse-reports.store', $ticket) }}" method="post">
                        @csrf
                        <label class="workspace-field">
                            <span>Reason</span>
                            <select name="reason" required>
                                <option value="">Select a reason</option>
                                <option value="spam" @selected(old('reason') === 'spam')>Spam or repeated duplicate tickets</option>
                                <option value="abusive" @selected(old('reason') === 'abusive')>Abusive or threatening content</option>
                                <option value="irrelevant" @selected(old('reason') === 'irrelevant')>Clearly irrelevant or deliberately false request</option>
                                <option value="repeated" @selected(old('reason') === 'repeated')>Repeated misuse after prior warning</option>
                                <option value="other" @selected(old('reason') === 'other')>Other conduct concern</option>
                            </select>
                            @error('reason')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        <label class="workspace-field">
                            <span>Details for admin review</span>
                            <textarea name="details" maxlength="1000" placeholder="Describe the behavior and relevant context.">{{ old('details') }}</textarea>
                            @error('details')<span class="form-field-error">{{ $message }}</span>@enderror
                        </label>
                        <button class="workspace-button workspace-button--secondary" type="submit">Submit report for review</button>
                        </form>
                    </div>
                </details>
            @endif

        </aside>
    </div>
</div>
@endsection
