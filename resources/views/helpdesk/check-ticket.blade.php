@extends('layouts.public')
@section('title', 'View Existing Tickets')
@section('content')
<section class="help-scene ticket-lookup-page">
    <div class="scene-shapes" aria-hidden="true">
        <span class="shape shape-one"></span>
        <span class="shape shape-two"></span>
        <span class="shape shape-three"></span>
        <span class="shape shape-four"></span>
        <span class="shape shape-five"></span>
        <span class="shape shape-six"></span>
    </div>

    <div class="lookup-panel {{ $ticket ? 'lookup-panel--ticket-view' : '' }}">
        @if (session('ticket_reply_unavailable') && ! $ticket)
            <aside class="ticket-status-notice" role="status">{{ session('ticket_reply_unavailable') }}</aside>
        @endif

        @if (! $ticket)
            <div class="ticket-lookup-intro">
                <h2>Check your request</h2>
                <p class="form-intro">Enter the ticket number from your confirmation email and the email address used to submit it. No account is needed.</p>
            </div>

            @if (session('ticket_view_closed'))
                <p class="ticket-view-closed" role="status">{{ session('ticket_view_closed') }}</p>
            @endif

            <form class="lookup-form" action="{{ route('ticket.lookup') }}" method="post">
                @csrf
                @if ($errors->any())
                    <ul class="form-validation-errors" role="alert">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif

                <label class="field-label" for="ticket-number">
                    <span>Ticket number:<b>*</b></span>
                    <input id="ticket-number" name="ticket" type="text" value="{{ old('ticket', $lookupTicketNumber) }}" placeholder="e.g. ED-2026-000123" autocapitalize="characters" autocomplete="off" required>
                </label>
                <label class="field-label" for="lookup-email">
                    <span>Email:<b>*</b></span>
                    <input id="lookup-email" type="email" name="email" value="{{ old('email', $lookupEmail ?: $rememberedEmail) }}" autocomplete="email" required>
                </label>

                <label class="remember-box" for="remember-email">
                    <input id="remember-email" name="remember_email" value="1" type="checkbox" @checked(old('remember_email', $rememberedEmail !== ''))>
                    <span>Remember my e-mail address</span>
                </label>

                <button type="submit" class="view-ticket-button">View Ticket</button>
            </form>

            <p class="lookup-help">Your ticket number is included in the confirmation email sent after submission.</p>
        @endif

        @if ($lookupAttempted && ! $ticket)
            <p class="ticket-lookup-message" role="status">No ticket matched those details. Check the ticket ID and email, then try again.</p>
        @elseif ($ticket)
            @if ($moderationWarning)
                <p class="client-conduct-warning" role="status"><strong>PCU Helpdesk conduct warning:</strong> This email has an active warning. Please use the helpdesk only for genuine support requests.</p>
            @endif
            @if (session('ticket_reply_status'))
                <p class="ticket-reply-success" role="status">
                    <span class="ticket-reply-success-icon" aria-hidden="true">✓</span>
                    {{ session('ticket_reply_status') }}
                </p>
            @endif
            @if (session('ticket_reply_error'))
                <aside class="ticket-status-notice" role="alert">{{ session('ticket_reply_error') }}</aside>
            @endif
            @if (in_array($ticket->status, ['Resolved', 'Closed'], true))
                <aside class="ticket-status-notice" role="status">
                    <p><strong>This ticket is {{ strtolower($ticket->status) }}.</strong></p>
                    <p>{{ $ticket->status }} tickets no longer accept replies or attachments. If you still need help, please <a href="{{ route('ticket.create') }}">submit a new ticket</a>.</p>
                </aside>
            @endif

            <section class="ticket-lookup-result ticket-view" aria-label="Ticket details">
                <header class="ticket-view-header">
                    <div class="ticket-view-topline">
                        <span class="ticket-view-eyebrow">Your support request</span>
                        <div class="ticket-view-actions">
                            <span class="ticket-view-number">{{ $ticket->ticket_number }}</span>
                            <div class="ticket-document-actions">
                                <form action="{{ route('ticket.download') }}" method="post" target="_blank">
                                    @csrf
                                    <input type="hidden" name="ticket" value="{{ $lookupTicketNumber }}">
                                    <input type="hidden" name="email" value="{{ $lookupEmail }}">
                                    <input type="hidden" name="print" value="1">
                                    <button class="ticket-document-button" type="submit">Print ticket</button>
                                </form>
                                <form action="{{ route('ticket.download') }}" method="post">
                                    @csrf
                                    <input type="hidden" name="ticket" value="{{ $lookupTicketNumber }}">
                                    <input type="hidden" name="email" value="{{ $lookupEmail }}">
                                    <button class="ticket-document-button" type="submit">Download ticket</button>
                                </form>
                            </div>
                            <form action="{{ route('ticket.view.close') }}" method="post">
                                @csrf
                                <button class="ticket-view-close-button" type="submit" aria-label="Close ticket view and hide these details">
                                    <span aria-hidden="true">×</span> Close ticket view
                                </button>
                            </form>
                        </div>
                    </div>
                    <h1>{{ $ticket->subject }}</h1>
                    <p class="ticket-view-created">Submitted {{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('F j, Y \a\t g:i A') }}</p>
                </header>

                <section class="ticket-progress-panel" aria-labelledby="ticket-progress-title">
                    <div class="ticket-progress-heading">
                        <div>
                            <span class="ticket-view-eyebrow">Your request at a glance</span>
                            <h2 id="ticket-progress-title">What happens next</h2>
                        </div>
                        <span class="ticket-view-status-badge ticket-view-status-badge--{{ \Illuminate\Support\Str::slug($ticket->status) }}">{{ $ticket->status }}</span>
                    </div>
                    <dl class="ticket-progress-details">
                        <div>
                            <dt>Department</dt>
                            <dd>{{ $ticket->department?->name ?? 'Being reviewed' }}</dd>
                        </div>
                        <div>
                            <dt>Assigned to</dt>
                            <dd>{{ $ticketProgress['assigned_to'] ?? 'Not assigned yet' }}</dd>
                        </div>
                        <div>
                            <dt>First response</dt>
                            <dd>
                                @if ($ticketProgress['first_response_received'])
                                    A support team member has replied.
                                @elseif ($ticketProgress['first_response_due_at'])
                                    @if ($ticketProgress['first_response_due_at']->isPast())
                                        The initial response estimate has passed; your request remains in the queue.
                                    @else
                                        Expected by {{ $ticketProgress['first_response_due_at']->copy()->timezone(config('app.display_timezone'))->format('F j, Y \a\t g:i A') }}
                                    @endif
                                @elseif (in_array($ticket->status, ['Resolved', 'Closed'], true))
                                    This ticket is complete.
                                @else
                                    No response estimate is available.
                                @endif
                            </dd>
                        </div>
                    </dl>
                    <p class="ticket-progress-guidance">
                        @if (in_array($ticket->status, ['Resolved', 'Closed'], true))
                            If you still need help, submit a new request.
                        @else
                            You can add details or files in the conversation below. We will email you when the support team replies.
                        @endif
                    </p>
                    <div class="ticket-progress-timeline">
                        <h3>Request timeline</h3>
                        <ol>
                            @foreach ($ticketProgress['timeline'] as $timelineItem)
                                <li>
                                    <span class="ticket-progress-timeline-marker" aria-hidden="true"></span>
                                    <div>
                                        <strong>{{ $timelineItem['title'] }}</strong>
                                        <p>{{ $timelineItem['description'] }}</p>
                                        <time datetime="{{ $timelineItem['created_at']->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">
                                            {{ $timelineItem['created_at']->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}
                                        </time>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>

                <div class="ticket-view-summary">
                    @foreach ($ticketDocument['detail_groups'] as $group)
                        <section class="ticket-summary-group {{ $group['title'] === 'Client information' ? 'ticket-summary-group--client' : '' }}" aria-label="{{ $group['title'] }}">
                            <h2>{{ $group['title'] }}</h2>
                            <dl class="ticket-summary-list">
                                @foreach ($group['details'] as $detail)
                                    <div class="{{ $detail['label'] === 'Email' ? 'ticket-detail--email' : '' }}">
                                        <dt>{{ $detail['label'] }}</dt>
                                        <dd>
                                            @if ($detail['label'] === 'Current status')
                                                <span class="ticket-view-status-badge ticket-view-status-badge--{{ \Illuminate\Support\Str::slug($detail['value']) }}">{{ $detail['value'] }}</span>
                                            @elseif ($detail['label'] === 'Email')
                                                <a href="mailto:{{ $detail['value'] }}">{{ $detail['value'] }}</a>
                                            @else
                                                {{ $detail['value'] }}
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>

                <section class="ticket-conversation" aria-labelledby="ticket-conversation-title">
                    <div class="ticket-conversation-heading">
                        <div>
                            <span class="ticket-view-eyebrow">Keep everything in one place</span>
                            <h2 id="ticket-conversation-title">Ticket conversation</h2>
                        </div>
                        <span class="ticket-conversation-count">{{ $ticket->comments->count() + 1 }} {{ \Illuminate\Support\Str::plural('message', $ticket->comments->count() + 1) }}</span>
                    </div>

                    <div class="ticket-conversation-list">
                        <article class="ticket-message ticket-message--requester">
                            <div class="ticket-message-avatar" aria-hidden="true">{{ strtoupper(substr($ticket->requester_name, 0, 1)) }}</div>
                            <div class="ticket-message-content">
                                <div class="ticket-message-meta">
                                    <strong>{{ $ticket->requester_name }}</strong>
                                    <span>Original request</span>
                                    <time datetime="{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">{{ $ticket->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</time>
                                </div>
                                <p>{{ $ticket->description }}</p>
                                @include('partials.message-attachments', [
                                    'attachments' => $ticket->attachments,
                                    'previewRouteName' => 'ticket.attachments.preview',
                                    'staffView' => false,
                                    'ticket' => $ticket,
                                    'lookupTicketNumber' => $lookupTicketNumber,
                                    'lookupEmail' => $lookupEmail,
                                    'publicShareable' => true,
                                ])
                            </div>
                        </article>

                        @foreach ($ticket->comments as $comment)
                            @php($isRequesterComment = $comment->author_id === null && $comment->author_name === $ticket->requester_name)
                            @php($publicAuthorName = $isRequesterComment ? 'You' : 'PCU IT Support')
                            <article class="ticket-message {{ $isRequesterComment ? 'ticket-message--requester' : 'ticket-message--staff' }}">
                                <div class="ticket-message-avatar" aria-hidden="true">
                                    @if ($isRequesterComment)
                                        {{ strtoupper(substr($ticket->requester_name, 0, 1)) }}
                                    @else
                                        <img src="{{ asset('images/Philippine_Christian_University_logo.png') }}" alt="">
                                    @endif
                                </div>
                                <div class="ticket-message-content">
                                    <div class="ticket-message-meta">
                                        <strong>{{ $publicAuthorName }}</strong>
                                        <span>{{ $isRequesterComment ? 'Your reply' : 'Support team' }}</span>
                                        <time datetime="{{ $comment->created_at->copy()->timezone(config('app.display_timezone'))->toIso8601String() }}">{{ $comment->created_at->copy()->timezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</time>
                                    </div>
                                    <p>{{ $comment->body }}</p>
                                    @include('partials.message-attachments', [
                                        'attachments' => $comment->attachments,
                                        'previewRouteName' => 'ticket.attachments.preview',
                                        'staffView' => false,
                                        'ticket' => $ticket,
                                        'lookupTicketNumber' => $lookupTicketNumber,
                                        'lookupEmail' => $lookupEmail,
                                        'publicShareable' => true,
                                    ])
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
                @include('partials.image-preview-dialog')

                @if (! in_array($ticket->status, ['Resolved', 'Closed'], true) && $ticketRepliesEnabled)
                <section class="ticket-reply-panel" aria-labelledby="client-ticket-reply-heading">
                    <div class="ticket-reply-panel-heading">
                        <span class="ticket-reply-icon" aria-hidden="true">↩</span>
                        <div>
                            <h2 id="client-ticket-reply-heading">Have more to add?</h2>
                            <p>Reply here to continue this conversation. Your message will go straight to the helpdesk team.</p>
                        </div>
                    </div>
                    <form class="ticket-reply-form" action="{{ route('ticket.reply') }}" method="post" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="ticket" value="{{ $lookupTicketNumber }}">
                        <input type="hidden" name="email" value="{{ $lookupEmail }}">
                        <label class="visually-hidden" for="client-ticket-reply">Your message</label>
                        @error('body')
                            <span class="form-field-error">{{ $message }}</span>
                        @enderror
                        <textarea id="client-ticket-reply" name="body" maxlength="5000" placeholder="Type your reply to the PCU Helpdesk..." required>{{ old('body') }}</textarea>
                        <div class="attachment-label message-attachment-input">
                            <div class="attachment-heading">
                                <label class="field-text" for="client-reply-attachments">Attach files:</label>
                                <small id="client-reply-attachment-count" class="attachment-count" data-attachment-count aria-live="polite"><span>0</span> / 5 files selected</small>
                            </div>
                            <label class="attachment-box" for="client-reply-attachments">
                                <input id="client-reply-attachments" name="attachment[]" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" multiple aria-describedby="client-reply-attachment-help client-reply-attachment-count client-reply-attachment-limit client-reply-attachment-list">
                                <span class="attachment-inner"><span class="attachment-icon">+</span><span>Choose files or drop them here</span></span>
                            </label>
                            <small id="client-reply-attachment-help" class="attachment-help">Attach up to 5 files per reply. PDF, JPG, PNG, DOC, or DOCX; each file up to 5 MB.</small>
                            <small id="client-reply-attachment-limit" class="attachment-limit-message" data-attachment-limit-message role="status" hidden></small>
                            <ul id="client-reply-attachment-list" class="attachment-list" data-attachment-list aria-live="polite" aria-relevant="additions removals"></ul>
                            @foreach ($errors->getMessages() as $field => $messages)
                                @if ($field === 'attachment' || str_starts_with($field, 'attachment.'))
                                    @foreach ($messages as $message)
                                        <span class="form-field-error">{{ $message }}</span>
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                        <div class="ticket-reply-form-footer">
                            <span>Your reply will be visible to the support team.</span>
                            <button type="submit" class="view-ticket-button">
                                Send reply <span aria-hidden="true">→</span>
                            </button>
                        </div>
                    </form>
                </section>
                @elseif (! in_array($ticket->status, ['Resolved', 'Closed'], true))
                    <aside class="ticket-status-notice" role="status">{{ $ticketRepliesMessage }}</aside>
                @endif

            </section>
        @endif
    </div>
</section>
@endsection