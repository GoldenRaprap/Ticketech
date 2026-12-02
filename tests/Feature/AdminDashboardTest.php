<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
                return isset(
                    $health['database'],
                    $health['disk'],
                    $health['queue'],
                    $health['security'],
                    $health['backup'],
                );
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

    public function test_admin_can_download_application_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $path = storage_path('logs/laravel.log');
        $existingContent = is_file($path) ? file_get_contents($path) : null;

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, 'test application log');

        try {
            $this->actingAs($admin)
                ->get(route('admin.system-settings.application-log.download'))
                ->assertOk()
                ->assertDownload('laravel.log');
        } finally {
            if ($existingContent !== null) {
                file_put_contents($path, $existingContent);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_admin_can_view_and_download_multiple_database_backups(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $backupDirectory = storage_path('app/backups');
        $backupFilename = 'ticketech-backup-2026-12-02-'.preg_replace('/\D/', '', (string) Str::uuid()).'.sql';
        $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.$backupFilename;

        if (! is_dir($backupDirectory)) {
            mkdir($backupDirectory, 0755, true);
        }
        file_put_contents($backupPath, 'backup snapshot');

        try {
            $this->actingAs($admin)
                ->get(route('admin.system-settings'))
                ->assertOk()
                ->assertSee('Backup history')
                ->assertSee($backupFilename)
                ->assertSee(route('admin.system-settings.operations-backups.download', ['filename' => $backupFilename]), false);

            $this->get(route('admin.system-settings.operations-backups.download', ['filename' => $backupFilename]))
                ->assertOk()
                ->assertDownload($backupFilename);
        } finally {
            if (is_file($backupPath)) {
                unlink($backupPath);
            }
        }
    }

    public function test_admin_can_clear_a_failed_job(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $failedJobId = DB::table('failed_jobs')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Test failed job',
            'failed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.system-settings.failed-jobs.clear', $failedJobId))
            ->assertRedirect(route('admin.system-settings'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('failed_jobs', ['id' => $failedJobId]);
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
