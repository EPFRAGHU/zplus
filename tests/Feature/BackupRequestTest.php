<?php

namespace Tests\Feature;

use App\Models\BackupRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Take backup now" (owner, 7 Dec 2026): developer asks, the server job claims it, backups:record answers it. */
class BackupRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_developer_requests_server_claims_and_result_shows_dump_completed(): void
    {
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->actingAs($dev)->get(route('backups.index'))->assertOk()->assertSee('Take backup now');

        $this->post(route('backups.request'), ['reason' => 'before CCRH payment fix'])->assertRedirect()->assertSessionHas('status');
        $req = BackupRequest::query()->sole();
        $this->assertSame('requested', $req->status);
        $this->assertDatabaseHas('activity_logs', ['section' => 'Backups', 'note' => 'Backup requested from the app (#'.$req->id.'): before CCRH payment fix']);
        $this->get(route('backups.index'))->assertSee('Waiting for the server');

        // A second press while one is waiting does not add another.
        $this->post(route('backups.request'))->assertSessionHas('status', fn ($m) => str_contains($m, 'already'));
        $this->assertSame(1, BackupRequest::query()->count());

        // The server job: claims once, then nothing to do.
        $this->artisan('backups:claim')->assertExitCode(0);
        $this->assertSame('running', $req->fresh()->status);
        $this->artisan('backups:claim')->assertExitCode(1);
        $this->get(route('backups.index'))->assertSee('Backup running');

        // The backup script reports the primary result: the request is done and says "-- Dump completed".
        $this->artisan('backups:record', ['--location' => 'primary', '--server' => 'vps', '--status' => 'ok', '--file' => 'db-2026-12-07.sql.gz', '--size' => '123456'])->assertSuccessful();
        $req->refresh();
        $this->assertSame('done', $req->status);
        $this->assertNotNull($req->backup_run_id);
        $this->get(route('dashboard'))->assertSee('Ends with "-- Dump completed": safe to go ahead', false);
    }

    public function test_failed_and_expired_requests_and_only_the_developer_can_ask(): void
    {
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->actingAs($dev)->post(route('backups.request'));
        $this->artisan('backups:claim')->assertExitCode(0);
        $this->artisan('backups:record', ['--location' => 'primary', '--server' => 'vps', '--status' => 'failed', '--note' => 'dump did not finish'])->assertSuccessful();
        $this->assertSame(['failed', 'dump did not finish'], [BackupRequest::query()->sole()->status, BackupRequest::query()->sole()->note]);

        // Nobody picked it up within 10 minutes: expired, and a new request is allowed.
        $this->post(route('backups.request'));
        BackupRequest::query()->where('status', 'requested')->update(['created_at' => now()->subMinutes(11)]);
        $this->get(route('backups.index'))->assertSee('Not picked up');
        $this->post(route('backups.request'))->assertSessionHas('status', fn ($m) => str_contains($m, 'Backup requested'));

        // A Super Admin who is not the developer cannot ask, and does not see the button.
        $boss = User::factory()->create(['role' => 'admin']);
        $boss->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($boss)->post(route('backups.request'))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee('Take backup now');
    }
}
