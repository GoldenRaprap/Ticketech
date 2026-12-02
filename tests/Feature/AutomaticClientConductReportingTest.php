<?php

namespace Tests\Feature;

use App\Models\ClientConductPhrase;
use App\Models\ClientConductPhraseSuggestion;
use App\Models\ClientModeration;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketMisuseReport;
use App\Models\User;
use App\Notifications\TicketEmailVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AutomaticClientConductReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.turnstile.site_key', '');
        config()->set('services.turnstile.secret_key', '');
    }

    public function test_spam_ticket_submission_is_rejected_and_email_blocked_after_verification(): void
    {
        Notification::fake();

        $this->post(route('ticket.store'), [
            'name' => 'Jamie Student',
            'student_id' => '2023000001',
            'email' => 'jamie@example.edu',
            'subject' => 'Claim your prize now',
            'message' => 'Claim your prize now by following this link.',
        ])->assertRedirect(route('ticket.submitted'));

        $this->assertDatabaseCount('pending_ticket_submissions', 1);
        $this->assertDatabaseCount('client_moderations', 0);

        $verificationUrl = null;
        Notification::assertSentOnDemand(
            TicketEmailVerification::class,
            function (
                TicketEmailVerification $notification,
                array $channels,
                AnonymousNotifiable $notifiable,
            ) use (&$verificationUrl): bool {
                $verificationUrl = $notification->verificationUrl;

                return $channels === ['mail']
                    && $notifiable->routeNotificationFor('mail') === 'jamie@example.edu';
            },
        );

        $this->assertNotNull($verificationUrl);
        $this->get($verificationUrl)->assertOk();
        $this->post($verificationUrl)->assertViewIs('helpdesk.ticket-email-rejected');

        $moderation = ClientModeration::query()->where('email', 'jamie@example.edu')->firstOrFail();
        $this->assertSame('blocked', $moderation->status);
        $this->assertStringContainsString('claim your prize now', $moderation->reason);
        $this->assertDatabaseCount('pending_ticket_submissions', 0);
        $this->assertDatabaseCount('tickets', 0);

        $this->from(route('ticket.create'))
            ->post(route('ticket.store'), [
                'name' => 'Jamie Student',
                'student_id' => '2023000001',
                'email' => 'jamie@example.edu',
                'subject' => 'A legitimate support request',
                'message' => 'I need help with my account.',
            ])
            ->assertRedirect(route('ticket.create'))
            ->assertSessionHasErrors('email');
    }

    public function test_spam_requester_reply_is_rejected_and_email_blocked(): void
    {
        Notification::fake();
        $ticket = $this->createTicket();

        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'Claim your prize now.',
        ])
            ->assertRedirect(route('ticket.check'))
            ->assertSessionHas(
                'ticket_reply_error',
                'This reply was blocked by automatic spam screening, and submissions from this email are now blocked. Contact PCU Helpdesk administration if you believe this is a mistake.',
            );

        $this->assertDatabaseMissing('ticket_comments', [
            'ticket_id' => $ticket->id,
            'body' => 'Claim your prize now.',
        ]);
        $this->assertDatabaseHas('client_moderations', [
            'email' => $ticket->requester_email,
            'status' => 'blocked',
            'cleared_at' => null,
        ]);

        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'I still need help with my account.',
        ])
            ->assertRedirect(route('ticket.check'))
            ->assertSessionHas(
                'ticket_reply_error',
                'Replies from this email address are blocked. Contact PCU Helpdesk administration if you believe this is a mistake.',
            );

        $this->assertDatabaseCount('ticket_comments', 0);
    }

    public function test_confirmed_ticket_with_a_direct_threat_creates_a_pending_report_for_admin_review(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->post(route('ticket.store'), [
            'name' => 'Jamie Student',
            'student_id' => '2023000001',
            'email' => 'jamie@example.edu',
            'subject' => "I'll hurt you",
            'message' => "I'll hurt you if this is not fixed.",
        ])->assertRedirect(route('ticket.submitted'));

        $this->assertDatabaseCount('ticket_misuse_reports', 0);
        $this->confirmPendingEmail();

        $ticket = Ticket::query()->firstOrFail();
        $report = TicketMisuseReport::query()->firstOrFail();

        $this->assertSame($ticket->id, $report->ticket_id);
        $this->assertSame('threatening', $report->reason);
        $this->assertSame('pending', $report->status);
        $this->assertNull($report->reporter_id);
        $this->assertStringContainsString('initial ticket submission', $report->details);
        $this->assertDatabaseHas('workspace_notifications', [
            'user_id' => $admin->id,
            'ticket_id' => $ticket->id,
            'type' => 'client_report',
            'title' => 'Automated client conduct report',
        ]);
        $this->assertDatabaseMissing('client_moderations', [
            'email' => 'jamie@example.edu',
            'cleared_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.moderation'))
            ->assertOk()
            ->assertSee('Automated screening')
            ->assertSee('Automated flag')
            ->assertSee('Matched indicators')
            ->assertSee('View ticket')
            ->assertSee(route('staff.ticket-detail', $ticket), false);

        $this->get(route('staff.ticket-detail', $ticket))
            ->assertOk()
            ->assertSee('Reported by Automated screening');

        $this->patch(route('admin.moderation.review', $report), ['action' => 'dismiss'])
            ->assertRedirect(route('admin.moderation'));

        $this->assertDatabaseHas('ticket_misuse_reports', [
            'id' => $report->id,
            'status' => 'reviewed',
            'action' => 'dismiss',
            'reviewed_by_id' => $admin->id,
        ]);
    }

    public function test_abusive_requester_reply_creates_a_pending_report_without_restricting_the_client(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = $this->createTicket();

        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'You are an idiot and you are useless.',
        ])->assertRedirect(route('ticket.check'));

        $report = TicketMisuseReport::query()->firstOrFail();

        $this->assertSame('abusive', $report->reason);
        $this->assertSame('pending', $report->status);
        $this->assertNull($report->reporter_id);
        $this->assertStringContainsString('requester reply', $report->details);
        $this->assertDatabaseHas('workspace_notifications', [
            'user_id' => $admin->id,
            'ticket_id' => $ticket->id,
            'type' => 'client_report',
        ]);
        $this->assertDatabaseMissing('client_moderations', [
            'email' => $ticket->requester_email,
            'cleared_at' => null,
        ]);
    }

    public function test_frustrated_but_non_abusive_requester_reply_does_not_create_a_report(): void
    {
        Notification::fake();
        $ticket = $this->createTicket();

        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'I am frustrated that the portal is unavailable. Please help.',
        ])->assertRedirect(route('ticket.check'));

        $this->assertDatabaseCount('ticket_misuse_reports', 0);
        $this->assertDatabaseHas('ticket_comments', [
            'ticket_id' => $ticket->id,
            'body' => 'I am frustrated that the portal is unavailable. Please help.',
            'is_internal' => false,
        ]);
        $this->assertDatabaseMissing('workspace_notifications', [
            'ticket_id' => $ticket->id,
            'type' => 'client_report',
        ]);
    }

    public function test_admin_can_add_update_and_disable_screening_phrases(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = $this->createTicket();

        $this->actingAs($admin)
            ->post(route('admin.moderation.phrases.store'), [
                'phrase' => 'Custom--marker phrase',
                'reason' => 'abusive',
            ])
            ->assertRedirect(route('admin.moderation'));

        $phrase = ClientConductPhrase::query()->where('phrase', 'custom marker phrase')->firstOrFail();
        $this->assertSame('abusive', $phrase->reason);
        $this->assertTrue($phrase->is_active);

        $this->from(route('admin.moderation'))
            ->post(route('admin.moderation.phrases.store'), [
                'phrase' => 'CUSTOM marker--phrase',
                'reason' => 'abusive',
            ])
            ->assertRedirect(route('admin.moderation'))
            ->assertSessionHasErrors('phrase');

        $this->get(route('admin.moderation'))
            ->assertOk()
            ->assertSee('Message screening phrases')
            ->assertSee('custom marker phrase')
            ->assertSee('Disable');

        $this->post(route('admin.moderation.phrases.store'), [
            'phrase' => 'Custom spam marker',
            'reason' => 'spam',
        ])->assertRedirect(route('admin.moderation'));

        $this->assertDatabaseHas('client_conduct_phrases', [
            'phrase' => 'custom spam marker',
            'reason' => 'spam',
            'is_active' => true,
        ]);

        $this->get(route('admin.moderation'))
            ->assertOk()
            ->assertSee('Spam (auto-block)');

        $this->put(route('admin.moderation.phrases.update', $phrase), [
            'phrase' => 'Another custom marker',
            'reason' => 'threatening',
        ])->assertRedirect(route('admin.moderation'));

        $phrase->refresh();
        $this->assertSame('another custom marker', $phrase->phrase);
        $this->assertSame('threatening', $phrase->reason);

        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'This has ANOTHER--custom marker in it.',
        ])->assertRedirect(route('ticket.check'));

        $report = TicketMisuseReport::query()->firstOrFail();
        $this->assertSame('threatening', $report->reason);
        $this->assertStringContainsString('another custom marker', $report->details);

        $this->patch(route('admin.moderation.phrases.activation', $phrase), [
            'is_active' => '0',
        ])->assertRedirect(route('admin.moderation'));

        $this->assertFalse($phrase->fresh()->is_active);
        $this->post(route('ticket.reply'), [
            'ticket' => $ticket->ticket_number,
            'email' => $ticket->requester_email,
            'body' => 'Another custom marker',
        ])->assertRedirect(route('ticket.check'));

        $this->assertDatabaseCount('ticket_misuse_reports', 1);
    }

    public function test_non_admin_cannot_manage_screening_phrases(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->post(route('admin.moderation.phrases.store'), [
                'phrase' => 'custom marker phrase',
                'reason' => 'abusive',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('client_conduct_phrases', [
            'phrase' => 'custom marker phrase',
        ]);
    }

    public function test_reviewed_non_dismissed_reports_generate_phrase_suggestions_for_admin_approval(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $reporter = User::factory()->create(['role' => 'staff']);
        $firstTicket = $this->createReportedTicket(
            'ED-2026-000011',
            'first-reporter@example.edu',
            'You are a terrible person for delaying the response.',
        );
        $secondTicket = $this->createReportedTicket(
            'ED-2026-000012',
            'second-reporter@example.edu',
            'You are a terrible person for delaying the response.',
        );
        $dismissedReport = $firstTicket->misuseReports()->create([
            'reporter_id' => $reporter->id,
            'reason' => 'abusive',
            'details' => 'The client used abusive language.',
        ]);
        $reviewedReport = $secondTicket->misuseReports()->create([
            'reporter_id' => $reporter->id,
            'reason' => 'abusive',
            'details' => 'The client used abusive language.',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.moderation.review', $dismissedReport), ['action' => 'dismiss'])
            ->assertRedirect(route('admin.moderation'));

        $this->actingAs($admin)
            ->patch(route('admin.moderation.review', $reviewedReport), ['action' => 'warn'])
            ->assertRedirect(route('admin.moderation'));

        $this->assertDatabaseCount('client_conduct_phrase_suggestions', 0);

        $thirdTicket = $this->createReportedTicket(
            'ED-2026-000013',
            'third-reporter@example.edu',
            'You are a terrible person for delaying the response.',
        );
        $thirdReport = $thirdTicket->misuseReports()->create([
            'reporter_id' => $reporter->id,
            'reason' => 'abusive',
            'details' => 'The client used abusive language.',
        ]);

        $this->patch(route('admin.moderation.review', $thirdReport), ['action' => 'warn'])
            ->assertRedirect(route('admin.moderation'));

        $suggestion = ClientConductPhraseSuggestion::query()
            ->where('phrase', 'you are a terrible')
            ->where('reason', 'abusive')
            ->firstOrFail();
        $this->assertSame(2, $suggestion->report_count);
        $this->assertSame('pending', $suggestion->status);
        $this->assertDatabaseMissing('client_conduct_phrases', ['phrase' => $suggestion->phrase]);

        $this->get(route('admin.moderation'))
            ->assertOk()
            ->assertSee('Suggested screening phrases')
            ->assertSee($suggestion->phrase)
            ->assertSee('Approve and activate');

        $dismissedSuggestion = ClientConductPhraseSuggestion::query()
            ->where('phrase', 'are a terrible person')
            ->firstOrFail();
        $this->actingAs($admin)
            ->post(route('admin.moderation.phrase-suggestions.dismiss', $dismissedSuggestion))
            ->assertRedirect(route('admin.moderation'));
        $this->assertDatabaseHas('client_conduct_phrase_suggestions', [
            'id' => $dismissedSuggestion->id,
            'status' => 'dismissed',
        ]);

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)
            ->post(route('admin.moderation.phrase-suggestions.approve', $suggestion))
            ->assertForbidden();

        $this->assertDatabaseMissing('client_conduct_phrases', ['phrase' => $suggestion->phrase]);

        $this->actingAs($admin)
            ->post(route('admin.moderation.phrase-suggestions.approve', $suggestion))
            ->assertRedirect(route('admin.moderation'));

        $this->assertDatabaseHas('client_conduct_phrases', [
            'phrase' => $suggestion->phrase,
            'reason' => 'abusive',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('client_conduct_phrase_suggestions', [
            'id' => $suggestion->id,
            'status' => 'approved',
        ]);
    }

    public function test_automated_report_suggestions_use_the_flagged_requester_reply(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            ['ED-2026-000014', 'first-automated@example.edu'],
            ['ED-2026-000015', 'second-automated@example.edu'],
        ] as [$ticketNumber, $email]) {
            $ticket = $this->createReportedTicket(
                $ticketNumber,
                $email,
                'Campus router configuration failure persisted for several weeks.',
            );
            $ticket->comments()->create([
                'author_name' => 'Jamie Student',
                'body' => 'You are an idiot and a terrible person.',
                'is_internal' => false,
            ]);
            $report = $ticket->misuseReports()->create([
                'reporter_id' => null,
                'reason' => 'abusive',
                'details' => 'Automated screening flagged possible abusive content in the requester reply.',
            ]);

            $this->actingAs($admin)
                ->patch(route('admin.moderation.review', $report), ['action' => 'block'])
                ->assertRedirect(route('admin.moderation'));
        }

        $this->assertDatabaseHas('client_conduct_phrase_suggestions', [
            'phrase' => 'a terrible person',
            'reason' => 'abusive',
            'report_count' => 2,
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('client_conduct_phrase_suggestions', [
            'phrase' => 'campus router configuration',
            'reason' => 'abusive',
        ]);
    }

    private function confirmPendingEmail(): void
    {
        $verificationUrl = null;

        Notification::assertSentOnDemand(
            TicketEmailVerification::class,
            function (
                TicketEmailVerification $notification,
                array $channels,
                AnonymousNotifiable $notifiable,
            ) use (&$verificationUrl): bool {
                $verificationUrl = $notification->verificationUrl;

                return $channels === ['mail']
                    && $notifiable->routeNotificationFor('mail') !== null;
            },
        );

        $this->assertNotNull($verificationUrl);
        $this->get($verificationUrl)->assertOk();
        $this->post($verificationUrl)->assertRedirect(route('ticket.submitted'));
    }

    private function createTicket(): Ticket
    {
        $department = Department::factory()->create();

        return Ticket::create([
            'ticket_number' => 'ED-2026-000001',
            'department_id' => $department->id,
            'requester_name' => 'Jamie Student',
            'student_id' => '2023000001',
            'requester_email' => 'jamie@example.edu',
            'requester_email_verified_at' => now(),
            'subject' => 'Cannot sign in',
            'description' => 'The portal does not accept my password.',
            'priority' => 'High',
            'status' => 'In Progress',
        ]);
    }

    private function createReportedTicket(string $ticketNumber, string $email, string $description): Ticket
    {
        $department = Department::factory()->create();

        return Ticket::create([
            'ticket_number' => $ticketNumber,
            'department_id' => $department->id,
            'requester_name' => 'Jamie Student',
            'student_id' => '2023000001',
            'requester_email' => $email,
            'requester_email_verified_at' => now(),
            'subject' => 'Client conduct report',
            'description' => $description,
            'priority' => 'High',
            'status' => 'In Progress',
        ]);
    }
}
