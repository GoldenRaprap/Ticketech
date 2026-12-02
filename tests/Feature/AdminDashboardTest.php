<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_counts_unique_ticket_requesters_instead_of_registered_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'requester']);

        $this->createTicket('ED-2026-000301', 'Jamie@example.edu');
        $this->createTicket('ED-2026-000302', 'JAMIE@example.edu');
        $this->createTicket('ED-2026-000303', 'alex@example.edu');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('requesterCount', 2);
    }

    public function test_admin_dashboard_includes_operations_health(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('operationsHealth', function (array $health): bool {
                return isset($health['database'], $health['disk'], $health['queue'], $health['security']);
            });
    }

    public function test_admin_can_review_failed_sign_ins_from_operations_health(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Review failed sign-ins in Audit Logs')
            ->assertSee(route('admin.audit-logs', ['event' => 'login_failed']), false);
    }

    private function createTicket(string $ticketNumber, string $requesterEmail): Ticket
    {
        return Ticket::create([
            'ticket_number' => $ticketNumber,
            'requester_name' => 'Jamie Student',
            'student_id' => 'PCU-001',
            'requester_email' => $requesterEmail,
            'subject' => 'Support request '.$ticketNumber,
            'description' => 'A test request.',
            'priority' => 'Medium',
            'status' => 'New',
        ]);
    }
}
