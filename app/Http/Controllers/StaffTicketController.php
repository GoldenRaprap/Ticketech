<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStaffTicketCommentRequest;
use App\Http\Requests\StoreStaffTicketRequest;
use App\Http\Requests\TransferStaffTicketRequest;
use App\Http\Requests\UpdateStaffTicketRequest;
use App\Models\Category;
use App\Models\ClientModeration;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WorkspaceNotification;
use App\Notifications\TicketRequesterUpdate;
use App\Services\ClientConductScreening;
use App\Services\ImmediateNotificationSender;
use App\Services\KnowledgeArticleSuggestionGenerator;
use App\Services\SlaRescueAssessor;
use App\Services\SlaSettings;
use App\Services\TicketDepartmentClassifier;
use App\Services\TicketNotificationRecipients;
use App\Services\TicketPriorityClassifier;
use App\Services\TicketResolutionSla;
use App\Services\TicketWorkloadAssigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StaffTicketController extends Controller
{
    public function create(): View
    {
        return view('staff.create-ticket');
    }

    public function store(
        StoreStaffTicketRequest $request,
        ClientConductScreening $conductScreening,
        TicketDepartmentClassifier $departmentClassifier,
        TicketPriorityClassifier $priorityClassifier,
        TicketResolutionSla $resolutionSla,
        TicketWorkloadAssigner $workloadAssigner,
        TicketNotificationRecipients $notificationRecipients,
    ): RedirectResponse {
        $validated = $request->validated();
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $storedAttachments = [];

        try {
            foreach ($request->file('attachment', []) ?? [] as $upload) {
                $path = $upload->store('ticket-attachments', 'private');

                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Unable to store a staff-created ticket attachment.');
                }

                $storedAttachments[] = [
                    'upload' => $upload,
                    'path' => $path,
                ];
            }

            $ticket = DB::transaction(function () use (
                $actor,
                $validated,
                $storedAttachments,
                $conductScreening,
                $departmentClassifier,
                $priorityClassifier,
                $resolutionSla,
                $workloadAssigner,
                $notificationRecipients,
            ): Ticket {
                $requesterEmail = Str::lower(trim($validated['email']));
                $moderation = ClientModeration::query()
                    ->where('email', $requesterEmail)
                    ->whereNull('cleared_at')
                    ->lockForUpdate()
                    ->first();

                if ($moderation?->status === 'blocked') {
                    throw ValidationException::withMessages([
                        'email' => 'Ticket creation is not available for this email address.',
                    ]);
                }

                $category = $departmentClassifier->resolve(
                    $validated['subject'],
                    $validated['message'],
                );
                $department = $category?->department;
                $departmentId = $department?->is_active ? $department->id : null;
                $categoryId = $departmentId === null ? null : $category?->id;
                $priorityClassification = $priorityClassifier->classifyWithMatch(
                    $validated['subject'],
                    $validated['message'],
                    $category === null ? null : trim($category->name.' '.$category->description),
                );
                $ticket = Ticket::query()->create([
                    'requester_name' => $validated['name'],
                    'student_id' => $validated['student_id'],
                    'requester_email' => $requesterEmail,
                    'requester_phone' => $validated['phone'] ?? null,
                    'department_id' => $departmentId,
                    'category_id' => $categoryId,
                    'subject' => $validated['subject'],
                    'description' => $validated['message'],
                    'priority' => $priorityClassification['priority'],
                    'status' => 'New',
                ]);

                $ticket->ticket_number = sprintf('ED-%s-%06d', now()->format('Y'), $ticket->getKey());
                $assignee = $workloadAssigner->assign($ticket);
                $resolutionSla->refresh($ticket);
                $ticket->save();
                $ticket->events()->create([
                    'actor_id' => $actor->id,
                    'event' => 'ticket_created',
                    'description' => $actor->displayName().' created this ticket for '.$ticket->requester_name.'.',
                ]);

                $routingStatus = match (true) {
                    $departmentId === null => 'needs_department',
                    $assignee === null => 'needs_staff_assignment',
                    default => 'assigned',
                };
                $triageDescription = match ($routingStatus) {
                    'needs_department' => 'Automated triage could not match the ticket text to an active category route. Department review is needed.',
                    'needs_staff_assignment' => "Automated triage routed this ticket to {$department->name}, but no eligible staff were available. Staff assignment is needed.",
                    default => "Automated triage matched the ticket text to category {$category->name}, routed it to {$department->name}, and assigned it to {$assignee->displayName()} based on current active workload.",
                };
                $ticket->events()->create([
                    'actor_name' => 'Automated triage',
                    'event' => 'automated_triage',
                    'description' => $triageDescription,
                    'properties' => [
                        'routing_status' => $routingStatus,
                        'category_id' => $categoryId,
                        'routed_category_id' => $categoryId,
                        'routing_method' => 'ticket_text',
                        'department_id' => $departmentId,
                        'assigned_to_user_id' => $assignee?->id,
                        'priority' => $priorityClassification['priority'],
                        'priority_keyword' => $priorityClassification['keyword'],
                    ],
                ]);
                $conductScreening->reportIfFlagged(
                    $ticket,
                    $ticket->subject."\n".$ticket->description,
                    'initial ticket submission',
                );

                foreach ($storedAttachments as $storedAttachment) {
                    $upload = $storedAttachment['upload'];
                    $ticket->attachments()->create([
                        'uploaded_by' => $actor->id,
                        'original_name' => basename(str_replace('\\', '/', $upload->getClientOriginalName())),
                        'disk' => 'private',
                        'path' => $storedAttachment['path'],
                        'mime_type' => $upload->getMimeType(),
                        'size_bytes' => $upload->getSize(),
                    ]);
                }

                $notificationRecipients->forNewTicket($ticket, null, $assignee?->id)
                    ->each(fn (User $user) => WorkspaceNotification::create([
                        'user_id' => $user->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $actor->id,
                        'type' => 'new_ticket',
                        'title' => 'New support ticket',
                        'message' => "{$ticket->ticket_number} · {$ticket->subject}",
                    ]));

                if ($assignee !== null) {
                    WorkspaceNotification::create([
                        'user_id' => $assignee->id,
                        'ticket_id' => $ticket->id,
                        'type' => 'assignment',
                        'title' => 'Ticket assigned to you',
                        'message' => "{$ticket->ticket_number} · {$ticket->subject} was assigned to you automatically.",
                    ]);
                }

                return $ticket;
            });
        } catch (Throwable $exception) {
            foreach ($storedAttachments as $storedAttachment) {
                Storage::disk('private')->delete($storedAttachment['path']);
            }

            throw $exception;
        }

        if (! $ticket->isVisibleTo($actor)) {
            return to_route('staff.tickets')
                ->with('status', 'Ticket created successfully and routed to another department.');
        }

        return to_route('staff.ticket-detail', $ticket)
            ->with('status', 'Ticket created successfully.');
    }

    public function index(Request $request, TicketResolutionSla $resolutionSla, SlaSettings $slaSettings): View
    {
        $user = $request->user();
        $slaRiskThreshold = $slaSettings->rescuePolicy()['minimum_risk_score'];
        $canViewAllDepartments = $user->isAdmin() || ($user->isDepartmentAdmin() && $user->department_id !== null);
        $requestedDepartmentId = $canViewAllDepartments
            ? $request->input('department_id')
            : $user->department_id;
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:New,Assigned,In Progress,Waiting for User,On Hold,Resolved,Closed'],
            'priority' => ['nullable', 'in:Urgent,High,Medium,Low'],
            'sla' => ['nullable', 'in:breached'],
            'department_id' => $canViewAllDepartments
                ? ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)]
                : ['prohibited'],
            'assignee' => [
                'nullable',
                'string',
                'max:20',
                Rule::when(
                    $request->input('assignee') !== 'unassigned',
                    ['integer', Rule::exists('users', 'id')->where(fn ($query) => $query
                        ->whereIn('role', ['staff', 'department_admin'])
                        ->where('employment_status', 'active')
                        ->where('staff_approval_status', 'approved')
                        ->when(
                            filled($requestedDepartmentId),
                            fn ($query) => $query->where('department_id', $requestedDepartmentId),
                            fn ($query) => $canViewAllDepartments ? $query : $query->whereRaw('1 = 0'),
                        ))],
                ),
            ],
        ]);

        $resolutionSla->initializeMissingDeadlines();

        $searchTerm = trim($filters['search'] ?? '');
        $selectedDepartmentId = $canViewAllDepartments
            ? (filled($filters['department_id'] ?? null)
                ? (int) $filters['department_id']
                : null)
            : $user->department_id;
        $departmentTickets = Ticket::query()
            ->when(
                $selectedDepartmentId !== null,
                fn ($query) => $query->where('department_id', $selectedDepartmentId),
                fn ($query) => $canViewAllDepartments ? $query : $query->whereRaw('1 = 0'),
            );
        $tickets = Ticket::query()
            ->where(function ($query) use ($searchTerm, $selectedDepartmentId, $canViewAllDepartments): void {
                if (! $canViewAllDepartments) {
                    if ($selectedDepartmentId === null) {
                        $query->whereRaw('1 = 0');
                    } else {
                        $query->where('department_id', $selectedDepartmentId);
                    }
                } elseif ($selectedDepartmentId !== null) {
                    $query->where('department_id', $selectedDepartmentId);
                }

                if (! $canViewAllDepartments && $searchTerm !== '') {
                    $query->orWhere('ticket_number', $searchTerm);
                }
            })
            ->with(['assignedTo:id,name', 'department:id,name'])
            ->when($searchTerm !== '', function ($query) use ($searchTerm): void {
                $query->where(function ($query) use ($searchTerm): void {
                    $query->where('ticket_number', 'like', '%'.$searchTerm.'%')
                        ->orWhere('subject', 'like', '%'.$searchTerm.'%')
                        ->orWhere('requester_name', 'like', '%'.$searchTerm.'%')
                        ->orWhere('requester_email', 'like', '%'.$searchTerm.'%');
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($query, string $priority) => $query->where('priority', $priority))
            ->when(($filters['sla'] ?? null) === 'breached', function ($query): void {
                $query->where(function ($query): void {
                    $query->where(function ($activeTickets): void {
                        $activeTickets
                            ->whereIn('status', ['New', 'Assigned', 'In Progress'])
                            ->whereNotNull('resolution_due_at')
                            ->where('resolution_due_at', '<=', now());
                    })->orWhere(function ($pausedTickets): void {
                        $pausedTickets
                            ->whereIn('status', ['Waiting for User', 'On Hold'])
                            ->whereNotNull('sla_paused_at')
                            ->whereNotNull('resolution_due_at')
                            ->whereColumn('resolution_due_at', '<=', 'sla_paused_at');
                    })->orWhere(function ($completedTickets): void {
                        $completedTickets
                            ->whereIn('status', ['Resolved', 'Closed'])
                            ->whereNotNull('resolved_at')
                            ->whereNotNull('resolution_due_at')
                            ->whereColumn('resolved_at', '>', 'resolution_due_at');
                    });
                });
            })
            ->when(($filters['assignee'] ?? null) === 'unassigned', fn ($query) => $query->whereNull('assigned_to_user_id'))
            ->when(
                isset($filters['assignee']) && $filters['assignee'] !== '' && $filters['assignee'] !== 'unassigned',
                fn ($query) => $query->where('assigned_to_user_id', $filters['assignee']),
            )
            ->orderByRaw("CASE WHEN status IN ('New', 'Assigned', 'In Progress') THEN 0 WHEN status IN ('Waiting for User', 'On Hold') THEN 1 WHEN status IN ('Resolved', 'Closed') THEN 2 ELSE 3 END")
            ->orderByRaw(
                "CASE WHEN status IN ('New', 'Assigned', 'In Progress') THEN CASE WHEN resolution_due_at <= ? THEN 0 WHEN resolution_warning_at <= ? THEN 1 ELSE 2 END ELSE 0 END",
                [now(), now()],
            )
            ->orderByRaw(
                "CASE WHEN status IN ('New', 'Assigned', 'In Progress') AND sla_risk_score >= ? THEN 0 ELSE 1 END",
                [$slaRiskThreshold],
            )
            ->orderByRaw("CASE WHEN status IN ('Resolved', 'Closed') THEN COALESCE(last_resolved_at, resolved_at) END DESC")
            ->orderByRaw("CASE WHEN status IN ('Resolved', 'Closed') THEN 4 ELSE CASE priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Medium' THEN 2 WHEN 'Low' THEN 3 ELSE 4 END END")
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('staff.tickets', [
            'tickets' => $tickets,
            'slaRiskThreshold' => $slaRiskThreshold,
            'filters' => $filters,
            'canFilterByDepartment' => $canViewAllDepartments,
            'departments' => $canViewAllDepartments
                ? Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'selectedDepartmentId' => $selectedDepartmentId,
            'assignees' => User::query()
                ->whereIn('role', ['staff', 'department_admin'])
                ->where('employment_status', 'active')
                ->where('staff_approval_status', 'approved')
                ->when(
                    $selectedDepartmentId !== null,
                    fn ($query) => $query->where('department_id', $selectedDepartmentId),
                    fn ($query) => $canViewAllDepartments ? $query : $query->whereRaw('1 = 0'),
                )
                ->orderBy('name')
                ->get(['id', 'name', 'nickname', 'role']),
            'ticketCount' => (clone $departmentTickets)->count(),
            'newCount' => (clone $departmentTickets)->where('status', 'New')->count(),
            'inProgressCount' => (clone $departmentTickets)->where('status', 'In Progress')->count(),
            'completedCount' => (clone $departmentTickets)->whereIn('status', ['Resolved', 'Closed'])->count(),
            'departmentName' => $selectedDepartmentId !== null
                ? Department::query()->whereKey($selectedDepartmentId)->value('name')
                : null,
        ]);
    }

    public function show(
        Request $request,
        Ticket $ticket,
        TicketWorkloadAssigner $workloadAssigner,
        TicketResolutionSla $resolutionSla,
        SlaSettings $slaSettings,
    ): View {
        $this->ensureStaffCanViewTicket($request);
        $ticket->load([
            'assignedTo:id,name,email',
            'department:id,name',
            'category:id,name',
            'comments' => fn ($query) => $query->with(['author:id,name,role', 'attachments'])->oldest(),
            'attachments' => fn ($query) => $query->whereNull('comment_id'),
            'events' => fn ($query) => $query->with('actor:id,name')->oldest(),
            'misuseReports' => fn ($query) => $query->with('reporter:id,name')->latest(),
        ]);
        $categories = Category::query()
            ->where(function ($query) use ($ticket): void {
                $query->where(function ($query): void {
                    $query->where('is_active', true)
                        ->whereNotNull('department_id')
                        ->whereHas('department', fn ($query) => $query->where('is_active', true));
                });

                if ($ticket->category_id !== null) {
                    $query->orWhereKey($ticket->category_id);
                }
            })
            ->with('department:id,name,is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'department_id', 'is_active']);
        $routableCategories = $categories->filter(
            fn (Category $category): bool => $category->is_active
                && $category->department_id !== null
                && $category->department?->is_active,
        )->values();
        $automatedTriageEvent = $ticket->events->firstWhere('event', 'automated_triage');
        $user = $request->user();
        $canWorkTicket = $ticket->isVisibleTo($user);
        $canManageTickets = $canWorkTicket && $user->canManageDepartmentTickets();
        $canChangeAssignment = $canManageTickets || (
            $user->role === 'staff'
            && $ticket->department_id === $user->department_id
            && ($ticket->assigned_to_user_id === null || $ticket->assigned_to_user_id === $user->id)
        );
        $isSlaAtRisk = in_array($ticket->status, ['New', 'Assigned', 'In Progress'], true)
            && $ticket->sla_risk_score >= $slaSettings->rescuePolicy()['minimum_risk_score'];
        $lastResolvedAt = $ticket->last_resolved_at ?? $ticket->resolved_at;
        $isSlaBreached = match (true) {
            $ticket->resolution_due_at === null => false,
            in_array($ticket->status, ['New', 'Assigned', 'In Progress'], true) => $ticket->resolution_due_at->lessThanOrEqualTo(now()),
            in_array($ticket->status, ['Waiting for User', 'On Hold'], true) => $ticket->sla_paused_at !== null
                && $ticket->resolution_due_at->lessThanOrEqualTo($ticket->sla_paused_at),
            in_array($ticket->status, ['Resolved', 'Closed'], true) => $ticket->resolved_at !== null
                && $ticket->resolved_at->greaterThan($ticket->resolution_due_at),
            default => false,
        };
        $firstAssignmentTargetMinutes = $resolutionSla->targetBusinessMinutes($ticket->priority, 'first_response');
        $firstAssignmentElapsedMinutes = $ticket->first_assigned_at
            ? $resolutionSla->businessMinutesBetween($ticket->created_at, $ticket->first_assigned_at)
            : null;
        $firstAssignmentSlaStatus = match (true) {
            $firstAssignmentElapsedMinutes !== null => $firstAssignmentElapsedMinutes <= $firstAssignmentTargetMinutes
                ? 'Met'
                : 'Missed',
            in_array($ticket->status, ['Resolved', 'Closed'], true) => 'Not assigned',
            default => 'Pending',
        };
        $resolutionSlaStatus = match (true) {
            $ticket->resolution_due_at === null => 'Unavailable',
            in_array($ticket->status, ['Resolved', 'Closed'], true) && $ticket->resolved_at === null => 'Unavailable',
            in_array($ticket->status, ['Resolved', 'Closed'], true) => $isSlaBreached ? 'Breached' : 'Met',
            in_array($ticket->status, ['Waiting for User', 'On Hold'], true) => $isSlaBreached
                ? 'Breached before pause'
                : 'Paused',
            in_array($ticket->status, ['New', 'Assigned', 'In Progress'], true) => $isSlaBreached
                ? 'Breached'
                : 'On track',
            default => 'Unavailable',
        };

        return view('staff.ticket-detail', [
            'ticket' => $ticket,
            'categories' => $categories,
            'routableCategories' => $routableCategories,
            'isSlaAtRisk' => $isSlaAtRisk,
            'isSlaBreached' => $isSlaBreached,
            'slaRiskReasons' => collect($ticket->sla_risk_factors ?? [])
                ->map(fn (string $factor): string => SlaRescueAssessor::factorLabels()[$factor] ?? $factor)
                ->values(),
            'suggestedHandoff' => $isSlaAtRisk && $canWorkTicket
                ? $workloadAssigner->recommendHandoff($ticket)
                : null,
            'automatedTriageStatus' => $automatedTriageEvent?->properties['routing_status'] ?? null,
            'canWorkTicket' => $canWorkTicket,
            'isCrossDepartmentView' => ! $canWorkTicket,
            'canManageTickets' => $canManageTickets,
            'canChangeAssignment' => $canChangeAssignment,
            'canTransferTicket' => $canManageTickets && ! in_array($ticket->status, ['Resolved', 'Closed'], true),
            'defaultHandoffNote' => TransferStaffTicketRequest::DEFAULT_HANDOFF_NOTE,
            'departments' => $canManageTickets
                ? Department::query()
                    ->where('is_active', true)
                    ->when(
                        $ticket->department_id !== null,
                        fn ($query) => $query->where('id', '<>', $ticket->department_id),
                    )
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'staffUsers' => $canChangeAssignment
                ? User::query()
                    ->where('employment_status', 'active')
                    ->where('staff_approval_status', 'approved')
                    ->when(
                        $user->role === 'staff' && $ticket->assigned_to_user_id === null,
                        fn ($query) => $query->whereKey($user->id),
                    )
                    ->where(function ($query) use ($ticket, $user): void {
                        $query->where(function ($query) use ($ticket): void {
                            if ($ticket->department_id === null) {
                                $query->whereRaw('1 = 0');
                            } else {
                                $query->whereIn('role', ['staff', 'department_admin'])
                                    ->where('department_id', $ticket->department_id);
                            }
                        });

                        if ($user->isAdmin()) {
                            $query->orWhere('role', 'admin');
                        }
                    })
                    ->orderBy('name')
                    ->get(['id', 'name', 'nickname', 'role'])
                : collect(),
            'ticketTiming' => [
                'first_assignment' => $ticket->first_assigned_at
                    ? $this->formatDuration($ticket->created_at->diffInSeconds($ticket->first_assigned_at))
                    : null,
                'resolution' => $lastResolvedAt
                    ? $this->formatDuration($ticket->created_at->diffInSeconds($lastResolvedAt))
                    : null,
                'first_assignment_sla' => [
                    'status' => $firstAssignmentSlaStatus,
                    'class' => match ($firstAssignmentSlaStatus) {
                        'Met' => 'status-pill--resolved',
                        'Missed', 'Not assigned' => 'priority-pill--urgent',
                        default => 'status-pill--in-progress',
                    },
                    'target' => $this->formatDuration($firstAssignmentTargetMinutes * 60).' business time',
                ],
                'resolution_sla' => [
                    'status' => $resolutionSlaStatus,
                    'class' => match ($resolutionSlaStatus) {
                        'Met' => 'status-pill--resolved',
                        'Breached', 'Breached before pause' => 'priority-pill--urgent',
                        'Paused' => 'status-pill--on-hold',
                        'On track' => 'status-pill--in-progress',
                        default => 'status-pill--new',
                    },
                    'target' => $this->formatDuration(
                        $resolutionSla->targetBusinessMinutes($ticket->priority, 'resolution') * 60,
                    ).' business time',
                ],
            ],
        ]);
    }

    public function updates(Request $request, Ticket $ticket): JsonResponse
    {
        $this->ensureStaffCanViewTicket($request);

        return response()->json([
            'latest_comment_id' => $ticket->comments()->max('id') ?? 0,
        ]);
    }

    public function update(
        UpdateStaffTicketRequest $request,
        Ticket $ticket,
        TicketResolutionSla $resolutionSla,
        TicketNotificationRecipients $notificationRecipients,
        ImmediateNotificationSender $notificationSender,
        KnowledgeArticleSuggestionGenerator $knowledgeArticleSuggestionGenerator,
    ): RedirectResponse {
        $validated = $request->validated();

        $previousStatus = DB::transaction(function () use (
            $request,
            $ticket,
            $validated,
            $resolutionSla,
            $notificationRecipients,
        ): string {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $previousStatus = $ticket->status;
            $previousPriority = $ticket->priority;
            $previousCategoryId = $ticket->category_id;
            $originalAssigneeId = $ticket->assigned_to_user_id;
            $wasSlaPaused = in_array($previousStatus, ['Waiting for User', 'On Hold'], true);

            if (
                in_array($previousStatus, ['Resolved', 'Closed'], true)
                && ! in_array($validated['status'], ['Resolved', 'Closed'], true)
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Resolved or closed tickets cannot be reopened.',
                ]);
            }

            $assigneeId = array_key_exists('assigned_to_user_id', $validated)
                ? ($validated['assigned_to_user_id'] !== null ? (int) $validated['assigned_to_user_id'] : null)
                : $originalAssigneeId;
            $ticket->assigned_to_user_id = $assigneeId;
            $ticket->priority = $validated['priority'] ?? $ticket->priority;
            if (array_key_exists('category_id', $validated)) {
                $ticket->category_id = $validated['category_id'] !== null
                    ? (int) $validated['category_id']
                    : null;
            }
            $ticket->status = $validated['status'];
            $isSlaPaused = in_array($ticket->status, ['Waiting for User', 'On Hold'], true);

            if ($assigneeId !== null && $originalAssigneeId !== $assigneeId) {
                $ticket->assigned_at = now();
                $ticket->first_assigned_at ??= $ticket->assigned_at;
            }

            if (! $wasSlaPaused && $isSlaPaused) {
                $ticket->sla_paused_at = now();
            } elseif ($wasSlaPaused && ! $isSlaPaused && $ticket->sla_paused_at !== null) {
                $ticket->sla_paused_minutes += $resolutionSla->businessMinutesBetween($ticket->sla_paused_at, now());
                $ticket->sla_paused_at = null;
            }

            if (in_array($ticket->status, ['Resolved', 'Closed'], true)) {
                if (! in_array($previousStatus, ['Resolved', 'Closed'], true) || $ticket->resolved_at === null) {
                    $ticket->resolved_at = now();
                    $ticket->last_resolved_at = $ticket->resolved_at;
                }
            } else {
                $ticket->resolved_at = null;
            }

            $ticket->save();

            if ($previousCategoryId !== $ticket->category_id) {
                $this->recordClassificationCorrection(
                    $ticket,
                    (int) $request->user()->id,
                    $previousCategoryId,
                    $ticket->category_id,
                    $ticket->department_id,
                    $ticket->department_id,
                );
            }

            if ($previousStatus !== $ticket->status) {
                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'actor_id' => $request->user()->id,
                    'event' => 'status_changed',
                    'description' => "Status changed from {$previousStatus} to {$ticket->status}.",
                    'properties' => [
                        'previous_status' => $previousStatus,
                        'new_status' => $ticket->status,
                    ],
                ]);

                $notificationRecipients->forTicket($ticket, $request->user()->id)
                    ->each(fn (User $user) => WorkspaceNotification::create([
                        'user_id' => $user->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $request->user()->id,
                        'type' => 'status_update',
                        'title' => 'Ticket status updated',
                        'message' => "{$ticket->ticket_number} · Status changed from {$previousStatus} to {$ticket->status}.",
                    ]));
            }

            if ($previousPriority !== $ticket->priority) {
                $automatedTriage = $ticket->events()
                    ->where('event', 'automated_triage')
                    ->latest('id')
                    ->first(['properties']);
                $automatedTriageProperties = $automatedTriage?->properties ?? [];
                $automatedPriority = $automatedTriageProperties['priority'] ?? null;

                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'actor_id' => $request->user()->id,
                    'event' => 'priority_changed',
                    'description' => "Priority changed to {$ticket->priority}.",
                    'properties' => [
                        'priority_feedback' => $previousPriority === $automatedPriority,
                        'previous_priority' => $previousPriority,
                        'new_priority' => $ticket->priority,
                        'matched_keyword' => $automatedTriageProperties['priority_keyword'] ?? null,
                    ],
                ]);

                $notificationRecipients->forTicket($ticket, $request->user()->id)
                    ->each(fn (User $user) => WorkspaceNotification::create([
                        'user_id' => $user->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $request->user()->id,
                        'type' => 'priority_update',
                        'title' => 'Ticket priority updated',
                        'message' => "{$ticket->ticket_number} · Priority changed from {$previousPriority} to {$ticket->priority}.",
                    ]));
            }

            if (
                $previousPriority !== $ticket->priority
                || ($wasSlaPaused && ! $isSlaPaused)
                || $ticket->resolution_due_at === null
            ) {
                $resolutionSla->refresh($ticket);
                $ticket->save();
            }

            if ($originalAssigneeId !== $assigneeId) {
                $assignee = $assigneeId ? User::find($assigneeId) : null;
                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'actor_id' => $request->user()->id,
                    'event' => 'assignment_changed',
                    'description' => $assignee ? "Assigned to {$assignee->name}." : 'Ticket assignment removed.',
                ]);

                $assignmentMessage = $assignee
                    ? "{$ticket->ticket_number} · {$ticket->subject} was assigned to {$assignee->displayName()}."
                    : "{$ticket->ticket_number} · {$ticket->subject} is no longer assigned.";

                $notificationRecipients->forTicket($ticket, $request->user()->id)
                    ->each(fn (User $user) => WorkspaceNotification::create([
                        'user_id' => $user->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $request->user()->id,
                        'type' => 'assignment',
                        'title' => $assignee?->id === $user->id ? 'Ticket assigned to you' : 'Ticket assignment updated',
                        'message' => $assignmentMessage,
                    ]));
            }

            return $previousStatus;
        });
        $ticket->refresh();

        if (
            ! in_array($previousStatus, ['Resolved', 'Closed'], true)
            && in_array($ticket->status, ['Resolved', 'Closed'], true)
        ) {
            $knowledgeArticleSuggestionGenerator->generateForTicket($ticket);
        }

        if ($previousStatus !== $ticket->status && $ticket->canEmailRequester()) {
            $notificationSender->sendToEmailAfterResponse($ticket->requester_email, new TicketRequesterUpdate(
                $ticket->requester_name,
                $ticket->ticket_number,
                $ticket->subject,
                "The status of your support ticket changed from {$previousStatus} to {$ticket->status}.",
                'Your support ticket status changed',
            ));
        }

        return to_route('staff.ticket-detail', $ticket)->with('status', 'Ticket updated successfully.');
    }

    public function transfer(
        TransferStaffTicketRequest $request,
        Ticket $ticket,
        TicketNotificationRecipients $notificationRecipients,
    ): RedirectResponse {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($ticket, $validated, $actor, $notificationRecipients): void {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            abort_unless($ticket->isVisibleTo($actor), 404);
            abort_if(in_array($ticket->status, ['Resolved', 'Closed'], true), 403);

            $sourceDepartment = $ticket->department;
            $targetDepartment = Department::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($validated['department_id']);
            abort_if($ticket->department_id === $targetDepartment->id, 403);

            $previousDepartmentId = $ticket->department_id;
            $previousAssigneeId = $ticket->assigned_to_user_id;
            $previousCategoryId = $ticket->category_id;
            $targetCategoryId = null;

            if (isset($validated['category_id'])) {
                $targetCategoryId = Category::query()
                    ->where('is_active', true)
                    ->where('department_id', $targetDepartment->id)
                    ->lockForUpdate()
                    ->whereKey($validated['category_id'])
                    ->value('id');

                if ($targetCategoryId === null) {
                    throw ValidationException::withMessages([
                        'category_id' => 'Select an active category assigned to the receiving department.',
                    ]);
                }
            }

            $ticket->department_id = $targetDepartment->id;
            $ticket->category_id = $targetCategoryId !== null ? (int) $targetCategoryId : null;
            $ticket->assigned_to_user_id = null;
            $ticket->assigned_at = null;
            $ticket->save();

            $this->recordClassificationCorrection(
                $ticket,
                (int) $actor->id,
                $previousCategoryId,
                $ticket->category_id,
                $previousDepartmentId,
                $ticket->department_id,
            );

            if ($sourceDepartment !== null) {
                $ticket->comments()->create([
                    'author_id' => $actor->id,
                    'author_name' => $actor->name,
                    'body' => "Handoff to {$targetDepartment->name}:\n\n".$validated['handoff_note'],
                    'is_internal' => true,
                ]);
            }

            $departmentEventDescription = $sourceDepartment === null
                ? "Ticket assigned to {$targetDepartment->name}."
                : "Ticket transferred from {$sourceDepartment->name} to {$targetDepartment->name}.";

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'actor_id' => $actor->id,
                'event' => 'department_transferred',
                'description' => $departmentEventDescription,
                'properties' => [
                    'from_department_id' => $previousDepartmentId,
                    'to_department_id' => $targetDepartment->id,
                    'previous_assignee_id' => $previousAssigneeId,
                    'previous_category_id' => $previousCategoryId,
                    'to_category_id' => $ticket->category_id,
                ],
            ]);

            if ($previousAssigneeId !== null) {
                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'actor_id' => $actor->id,
                    'event' => 'assignment_changed',
                    'description' => 'Ticket assignment removed during department transfer.',
                ]);
            }

            $sourceDepartmentName = $sourceDepartment?->name ?? 'an unassigned department';
            $targetDepartmentName = $targetDepartment->name;
            $notificationRecipients->forTicket($ticket, $actor->id)
                ->each(fn (User $user) => WorkspaceNotification::create([
                    'user_id' => $user->id,
                    'ticket_id' => $ticket->id,
                    'actor_id' => $actor->id,
                    'type' => 'department_transfer',
                    'title' => $sourceDepartment === null
                        ? 'Ticket assigned to a department'
                        : 'Ticket transferred between departments',
                    'message' => $sourceDepartment === null
                        ? "{$ticket->ticket_number} · {$ticket->subject} was assigned to {$targetDepartmentName}."
                        : "{$ticket->ticket_number} · {$ticket->subject} was transferred from {$sourceDepartmentName} to {$targetDepartmentName}.",
                ]));
        });

        return to_route('staff.ticket-detail', $ticket)
            ->with('status', 'Ticket transferred to the receiving department queue.');
    }

    private function recordClassificationCorrection(
        Ticket $ticket,
        int $actorId,
        ?int $previousCategoryId,
        ?int $newCategoryId,
        ?int $previousDepartmentId,
        ?int $newDepartmentId,
    ): void {
        $automatedTriage = $ticket->events()
            ->where('event', 'automated_triage')
            ->latest('id')
            ->first(['properties']);
        $automatedProperties = $automatedTriage?->properties ?? [];
        $automatedCategoryId = $automatedProperties['routed_category_id']
            ?? $automatedProperties['category_id']
            ?? null;
        $automatedDepartmentId = $automatedProperties['department_id'] ?? null;
        $categoryFeedback = $newCategoryId !== null
            && ($automatedTriage !== null
                ? (int) ($automatedCategoryId ?? 0) !== $newCategoryId
                    || (int) ($automatedDepartmentId ?? 0) !== (int) ($newDepartmentId ?? 0)
                : $previousCategoryId !== $newCategoryId
                    || $previousDepartmentId !== $newDepartmentId);
        $departmentFeedback = $automatedTriage !== null
            ? (int) ($automatedDepartmentId ?? 0) !== (int) ($newDepartmentId ?? 0)
            : $previousDepartmentId !== $newDepartmentId;

        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'actor_id' => $actorId,
            'event' => 'category_changed',
            'description' => 'Ticket classification updated by staff.',
            'properties' => [
                'category_feedback' => $categoryFeedback,
                'department_feedback' => $departmentFeedback,
                'previous_category_id' => $previousCategoryId,
                'new_category_id' => $newCategoryId,
                'automated_category_id' => $automatedCategoryId,
                'previous_department_id' => $previousDepartmentId,
                'new_department_id' => $newDepartmentId,
            ],
        ]);
    }

    public function comment(
        StoreStaffTicketCommentRequest $request,
        Ticket $ticket,
        TicketNotificationRecipients $notificationRecipients,
        ImmediateNotificationSender $notificationSender,
    ): RedirectResponse {
        $validated = $request->validated();
        $isInternal = (bool) ($validated['is_internal'] ?? false);
        $uploads = $request->file('attachment', []) ?? [];
        $storedAttachments = [];

        try {
            foreach ($uploads as $upload) {
                $path = $upload->store('ticket-attachments', 'private');

                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Unable to store a staff ticket comment attachment.');
                }

                $storedAttachments[] = [
                    'upload' => $upload,
                    'path' => $path,
                ];
            }

            DB::transaction(function () use (
                $request,
                $ticket,
                $validated,
                $isInternal,
                $storedAttachments,
                $notificationRecipients,
                $notificationSender,
            ): void {
                $comment = $ticket->comments()->create([
                    'author_id' => $request->user()->id,
                    'author_name' => $request->user()->name,
                    'body' => $validated['body'],
                    'is_internal' => $isInternal,
                ]);

                foreach ($storedAttachments as $storedAttachment) {
                    $upload = $storedAttachment['upload'];
                    $comment->attachments()->create([
                        'ticket_id' => $ticket->id,
                        'uploaded_by' => $request->user()->id,
                        'original_name' => basename($storedAttachment['path']),
                        'disk' => 'private',
                        'path' => $storedAttachment['path'],
                        'mime_type' => $upload->getMimeType(),
                        'size_bytes' => $upload->getSize(),
                    ]);
                }

                TicketEvent::create([
                    'ticket_id' => $ticket->id,
                    'actor_id' => $request->user()->id,
                    'event' => $isInternal ? 'internal_note_added' : 'comment_added',
                    'description' => $isInternal
                        ? "{$request->user()->name} added an internal note."
                        : "{$request->user()->name} replied to the requester.",
                ]);

                $notificationType = $isInternal ? 'internal_note' : 'reply';
                $notificationTitle = $isInternal ? 'New internal note' : 'New ticket reply';
                $notificationRecipients->forTicket($ticket, $request->user()->id)
                    ->each(fn (User $user) => WorkspaceNotification::create([
                        'user_id' => $user->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $request->user()->id,
                        'type' => $notificationType,
                        'title' => $notificationTitle,
                        'message' => "{$ticket->ticket_number} · {$ticket->subject} received a ".($isInternal ? 'staff note.' : 'reply.'),
                    ]));

                if (! $isInternal && $ticket->canEmailRequester()) {
                    $notificationSender->sendToEmail($ticket->requester_email, new TicketRequesterUpdate(
                        $ticket->requester_name,
                        $ticket->ticket_number,
                        $ticket->subject,
                        $validated['body'],
                        'A reply was added to your support ticket',
                    ));
                }
            });
        } catch (Throwable $exception) {
            foreach ($storedAttachments as $storedAttachment) {
                Storage::disk('private')->delete($storedAttachment['path']);
            }

            throw $exception;
        }

        return to_route('staff.ticket-detail', $ticket)->with('status', 'Reply added successfully.');
    }

    public function reportClient(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->ensureTicketVisible($request, $ticket);

        $validated = $request->validate([
            'reason' => ['required', 'in:spam,abusive,irrelevant,repeated,other'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $ticket, $validated): void {
            $report = $ticket->misuseReports()->create([
                'reporter_id' => $request->user()->id,
                'reason' => $validated['reason'],
                'details' => $validated['details'] ?? null,
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'actor_id' => $request->user()->id,
                'event' => 'client_reported',
                'description' => "{$request->user()->name} submitted a client conduct report for administrator review.",
            ]);

            User::query()
                ->where('role', 'admin')
                ->where('employment_status', 'active')
                ->where('staff_approval_status', 'approved')
                ->get(['id'])
                ->each(
                    fn (User $admin) => WorkspaceNotification::create([
                        'user_id' => $admin->id,
                        'ticket_id' => $ticket->id,
                        'actor_id' => $request->user()->id,
                        'type' => 'client_report',
                        'title' => 'Client conduct report for review',
                        'message' => "{$ticket->ticket_number} · {$validated['reason']}",
                    ]),
                );
        });

        return to_route('staff.ticket-detail', $ticket)->with('status', 'Client report submitted for administrator review.');
    }

    public function downloadAttachment(Request $request, Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        $this->ensureStaffCanViewTicket($request);
        abort_unless($attachment->ticket_id === $ticket->id && $attachment->disk === 'private', 404);

        $disk = Storage::disk('private');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }

    private function ensureTicketVisible(Request $request, Ticket $ticket): void
    {
        abort_unless($ticket->isVisibleTo($request->user()), 404);
    }

    private function ensureStaffCanViewTicket(Request $request): void
    {
        abort_unless($request->user()?->isStaff(), 404);
    }

    private function formatDuration(float|int $seconds): string
    {
        $minutes = intdiv(max(0, (int) $seconds), 60);
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $remainingMinutes = $minutes % 60;

        if ($days > 0) {
            return "{$days}d {$hours}h {$remainingMinutes}m";
        }

        if ($hours > 0) {
            return "{$hours}h {$remainingMinutes}m";
        }

        return $minutes > 0 ? "{$minutes}m" : 'Under 1m';
    }
}
