<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\BackupJob;
use App\Models\BackupRun;
use App\Models\Organization;
use App\Models\Party;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class WorkspaceBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('backups');

        parent::tearDown();
    }

    /** @return array{0: User, 1: Organization} */
    private function workspace(string $name, string $role = 'owner'): array
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => $name]);
        $organization->users()->attach($user->id, ['role' => $role]);

        return [$user, $organization];
    }

    private function as(User $user, Organization $organization): static
    {
        return $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return $overrides + ['name' => 'All backup', 'run_type' => 'manual', 'groups' => ['parties', 'nope'], 'keep_last' => 2];
    }

    public function test_a_backup_holds_only_the_workspace_rows_and_can_be_downloaded(): void
    {
        [$owner, $organization] = $this->workspace('Mine');
        [, $other] = $this->workspace('Other');

        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        Party::factory()->count(2)->create();
        app(TenantContext::class)->set($other, OrganizationRole::Owner);
        Party::factory()->count(3)->create();

        $job = $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload())->assertCreated()->assertJsonPath('groups', ['parties'])->json();
        $this->as($owner, $organization)->postJson("/api/workspace-backups/jobs/{$job['id']}/run")->assertStatus(202);

        $run = BackupRun::query()->sole();
        $this->assertSame('completed', $run->status);
        $this->assertSame(2, $run->rows_count);

        $this->as($owner, $organization)->get("/api/workspace-backups/runs/{$run->id}/download")->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($run->relativePath())) === true);
        $this->assertCount(2, array_filter(explode("\n", (string) $zip->getFromName('data/parties.ndjson'))));
        $this->assertSame($organization->id, json_decode((string) $zip->getFromName('manifest.json'), true)['organization_id']);
        $this->assertFalse($zip->getFromName('data/products.ndjson'));
        $zip->close();

        $this->as($owner, $organization)->getJson('/api/workspace-backups')->assertOk()->assertJsonCount(1, 'runs')->assertJsonPath('runs.0.status', 'completed');

        $this->as($owner, $organization)->postJson("/api/workspace-backups/jobs/{$job['id']}/run")->assertStatus(202);
        $second = BackupRun::query()->latest('id')->first();
        $this->assertTrue(Storage::disk('local')->exists($second->relativePath()));

        $this->as($owner, $organization)->deleteJson("/api/workspace-backups/runs/{$second->id}")->assertOk();
        $this->assertNull(BackupRun::query()->find($second->id));
    }

    public function test_only_owners_and_admins_manage_backups_and_never_those_of_another_workspace(): void
    {
        [$owner, $organization] = $this->workspace('Mine');
        [$employee] = [User::factory()->create()];
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        [$stranger, $other] = $this->workspace('Other');

        $job = $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload())->assertCreated()->json();

        $this->as($employee, $organization)->getJson('/api/workspace-backups')->assertForbidden();
        $this->as($employee, $organization)->postJson('/api/workspace-backups/jobs', $this->payload())->assertForbidden();
        $this->as($stranger, $other)->postJson("/api/workspace-backups/jobs/{$job['id']}/run")->assertNotFound();
        $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload(['groups' => ['nope']]))->assertStatus(422);
        $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload(['run_type' => 'scheduler']))->assertStatus(422);
    }

    public function test_scheduled_jobs_run_when_due_and_old_backups_are_pruned(): void
    {
        [$owner, $organization] = $this->workspace('Mine');

        $job = $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload(['run_type' => 'scheduler', 'schedule_type' => 'daily', 'hour' => 3, 'minute' => 15]))->assertCreated()->json();
        $this->assertNotNull(BackupJob::query()->find($job['id'])->next_run_at);

        $this->travelTo(now()->addDays(2));

        foreach ([1, 2, 3] as $round) {
            BackupJob::query()->update(['next_run_at' => now()->subMinute()]);
            Artisan::call('backups:run-due');
            $this->travel(1)->seconds();
        }

        $this->assertSame(2, BackupRun::query()->where('status', 'completed')->count());
        $this->assertTrue(BackupJob::query()->sole()->next_run_at->isFuture());
        $this->assertSame('scheduler', BackupRun::query()->first()->run_type);
    }

    public function test_restore_puts_the_workspace_rows_back_after_a_safety_backup_and_needs_the_owner_and_the_name(): void
    {
        [$owner, $organization] = $this->workspace('Restore Co');
        [, $other] = $this->workspace('Other Co');

        app(TenantContext::class)->set($other, OrganizationRole::Owner);
        Party::factory()->count(2)->create();
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $parties = Party::factory()->count(2)->create();

        $job = $this->as($owner, $organization)->postJson('/api/workspace-backups/jobs', $this->payload())->assertCreated()->json();
        $this->as($owner, $organization)->postJson("/api/workspace-backups/jobs/{$job['id']}/run")->assertStatus(202);
        $backup = BackupRun::query()->where('run_type', 'manual')->sole();

        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        Party::factory()->create();
        $parties->first()->forceFill(['city' => 'Changed City'])->save();
        $this->assertSame(3, Party::query()->count());

        $admin = User::factory()->create();
        $organization->users()->attach($admin->id, ['role' => 'admin']);
        $this->as($admin, $organization)->postJson('/api/workspace-backups/restore/inspect', ['run_id' => $backup->id])->assertForbidden();

        $summary = $this->as($owner, $organization)->postJson('/api/workspace-backups/restore/inspect', ['run_id' => $backup->id])->assertOk()->assertJsonPath('groups', ['parties'])->json();
        $this->assertNull($summary['token']);

        $restore = ['run_id' => $backup->id, 'groups' => ['parties'], 'confirm' => 'Restore Co'];
        $this->as($owner, $organization)->postJson('/api/workspace-backups/restore', ['confirm' => 'nope'] + $restore)->assertStatus(422);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->assertSame(3, Party::query()->count());

        $this->as($owner, $organization)->postJson('/api/workspace-backups/restore', $restore)->assertStatus(202);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $this->assertSame(2, Party::query()->count());
        $this->assertNotSame('Changed City', Party::query()->find($parties->first()->id)->city);
        $this->assertSame(2, Party::query()->withoutGlobalScopes()->where('organization_id', $other->id)->count());
        $this->assertSame('completed', BackupRun::query()->where('run_type', 'restore')->sole()->status);
        $this->assertSame('completed', BackupRun::query()->where('run_type', 'safety')->sole()->status);
    }

    public function test_restore_refuses_files_that_are_not_backups_or_belong_to_another_workspace(): void
    {
        [$owner, $organization] = $this->workspace('Mine');
        [$stranger, $other] = $this->workspace('Other');

        $job = $this->as($stranger, $other)->postJson('/api/workspace-backups/jobs', $this->payload())->assertCreated()->json();
        $this->as($stranger, $other)->postJson("/api/workspace-backups/jobs/{$job['id']}/run")->assertStatus(202);
        $foreign = Storage::disk('local')->path(BackupRun::query()->sole()->relativePath());

        $upload = fn (string $path) => $this->as($owner, $organization)->post('/api/workspace-backups/restore/inspect', ['file' => new UploadedFile($path, 'backup.zip', 'application/zip', null, true)], ['Accept' => 'application/json']);

        $upload($foreign)->assertStatus(422)->assertJsonPath('code', 'other_workspace');

        $junk = tempnam(sys_get_temp_dir(), 'zz');
        $zip = new ZipArchive;
        $zip->open($junk, ZipArchive::OVERWRITE);
        $zip->addFromString('../evil.php', '<?php');
        $zip->close();

        $upload($junk)->assertStatus(422)->assertJsonPath('code', 'not_a_backup');
        @unlink($junk);
    }
}
