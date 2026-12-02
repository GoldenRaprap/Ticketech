<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketRetentionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketRetentionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enable_retention_policy(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.system-settings.ticket-retention.update'), [
                'retention_enabled' => '1',
                'retention_days' => '180',
            ])
            ->assertRedirect(route('admin.system-settings'))
            ->assertSessionHas('status', 'Ticket retention enabled for 180 days.');

        $this->assertDatabaseHas('system_settings', [
            'setting' => TicketRetentionPolicy::ENABLED_SETTING,
            'value' => '1',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'setting' => TicketRetentionPolicy::DAYS_SETTING,
            'value' => '180',
        ]);
    }

    public function test_retention_policy_rejects_days_outside_supported_range(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.system-settings'))
            ->put(route('admin.system-settings.ticket-retention.update'), [
                'retention_enabled' => '1',
                'retention_days' => '29',
            ])
            ->assertRedirect(route('admin.system-settings'))
            ->assertSessionHasErrors(['retention_days']);

        $this->assertDatabaseMissing('system_settings', [
            'setting' => TicketRetentionPolicy::ENABLED_SETTING,
        ]);
        $this->assertDatabaseMissing('system_settings', [
            'setting' => TicketRetentionPolicy::DAYS_SETTING,
        ]);
    }

    public function test_non_admin_cannot_change_or_run_retention_policy(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)
            ->put(route('admin.system-settings.ticket-retention.update'), [
                'retention_enabled' => '1',
                'retention_days' => '365',
            ])
            ->assertForbidden();

        $this->post(route('admin.system-settings.ticket-retention.run'))
            ->assertForbidden();
    }

    public function test_cleanup_soft_deletes_only_old_resolved_or_closed_tickets(): void
    {
        $this->freezeTime(function (): void {
            $department = Department::factory()->create();
            $oldResolved = $this->createTicket($department, 'ED-2026-RET-001', 'Resolved', now()->subDays(366));
            $oldClosed = $this->createTicket($department, 'ED-2026-RET-002', 'Closed', now()->subDays(400));
            $recentResolved = $this->createTicket($department, 'ED-2026-RET-003', 'Resolved', now()->subDays(100));
            $activeTicket = $this->createTicket($department, 'ED-2026-RET-004', 'In Progress', null);

            $this->updateSetting(TicketRetentionPolicy::ENABLED_SETTING, '1');
            $this->updateSetting(TicketRetentionPolicy::DAYS_SETTING, '365');

            $this->artisan('tickets:apply-retention-policy')
                ->assertSuccessful()
                ->expectsOutput('Soft-deleted 2 ticket(s) under the retention policy.');

            $this->assertSoftDeleted('tickets', ['id' => $oldResolved->id]);
            $this->assertSoftDeleted('tickets', ['id' => $oldClosed->id]);
            $this->assertDatabaseHas('tickets', ['id' => $recentResolved->id, 'deleted_at' => null]);
            $this->assertDatabaseHas('tickets', ['id' => $activeTicket->id, 'deleted_at' => null]);
        });
    }

    public function test_disabled_retention_policy_does_not_delete_tickets(): void
    {
        $this->freezeTime(function (): void {
            $department = Department::factory()->create();
            $oldResolved = $this->createTicket($department, 'ED-2026-RET-005', 'Resolved', now()->subDays(800));

            $this->updateSetting(TicketRetentionPolicy::ENABLED_SETTING, '0');
            $this->updateSetting(TicketRetentionPolicy::DAYS_SETTING, '365');

            $this->artisan('tickets:apply-retention-policy')
                ->assertSuccessful();

            $this->assertDatabaseHas('tickets', ['id' => $oldResolved->id, 'deleted_at' => null]);
        });
    }

    private function createTicket(
        Department $department,
        string $ticketNumber,
        string $status,
        ?Carbon $resolvedAt,
    ): Ticket {
        return Ticket::create([
            'ticket_number' => $ticketNumber,
            'department_id' => $department->id,
            'requester_name' => 'Retention Test',
            'student_id' => 'PCU-RETENTION',
            'requester_email' => 'retention@example.edu',
            'subject' => 'Retention policy test',
            'description' => 'Test ticket retention behavior.',
            'status' => $status,
            'resolved_at' => $resolvedAt,
        ]);
    }

    private function updateSetting(string $setting, string $value): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['setting' => $setting],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
