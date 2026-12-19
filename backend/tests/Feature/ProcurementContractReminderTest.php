<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Notifications\ContractReminders;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProcurementContractReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_reminders_are_opt_in_deduplicated_and_recheck_membership_and_source_permission(): void
    {
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Synthetic factory']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingIn($owner, $organization);
        $supplier = $this->postJson('/api/parties', ['type' => 'company', 'company_name' => 'PRIVATE-SUPPLIER', 'roles' => ['supplier']])->assertCreated()->json('data.id');
        $api = '/api/procurement/contracts';
        $settings = $api.'/reminders/settings';
        $contract = $this->postJson($api, [
            'supplier_id' => $supplier, 'title' => 'PRIVATE-CONTRACT', 'value' => '54321',
            'starts_on' => today()->subDays(10)->toDateString(), 'ends_on' => today()->addDays(5)->toDateString(), 'notice_days' => 7,
        ])->assertCreated()->json('data.id');
        $path = $api.'/'.$contract;
        $late = $this->postJson($path.'/obligations', ['title' => 'PRIVATE-OVERDUE', 'due_on' => today()->subDay()->toDateString()])->assertCreated()->json('data.id');
        $this->postJson($path.'/obligations', ['title' => 'PRIVATE-SOON', 'due_on' => today()->addDays(3)->toDateString()])->assertCreated();
        $this->postJson($path.'/obligations', ['title' => 'PRIVATE-LATER', 'due_on' => today()->addDays(8)->toDateString()])->assertCreated();
        $this->postJson($path.'/transition', ['status' => 'active', 'reason' => 'Synthetic activation'])->assertOk();
        $this->getJson($settings)->assertOk()->assertJsonPath('enabled', false);
        $reminders = app(ContractReminders::class);
        $reminders->syncOrganization($organization->id);
        $this->assertDatabaseMissing('workspace_notifications', ['category' => ContractReminders::CATEGORY]);

        $viewer = User::factory()->create();
        $organization->users()->attach($viewer->id, ['role' => 'admin']);
        $this->actingIn($viewer, $organization);
        $this->patchJson($settings, ['enabled' => true, 'obligation_days' => 31])->assertUnprocessable();
        $this->patchJson($settings, ['enabled' => true, 'obligation_days' => 3])->assertOk()->assertJsonPath('enabled', true);
        $notices = '/api/notifications?category=procurement';
        $this->getJson($notices.'&unread=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonFragment(['kind' => 'proc_contract_soon'])->assertJsonFragment(['kind' => 'proc_obligation_soon'])
            ->assertJsonFragment(['kind' => 'proc_obligation_overdue'])->assertDontSee('PRIVATE-')->assertDontSee('54321');
        $reminders->syncOrganization($organization->id);
        $this->getJson($notices.'&unread=1')->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(3, DB::table('workspace_notifications')->where('category', ContractReminders::CATEGORY)->count());

        $this->actingIn($owner, $organization);
        $this->getJson($notices)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($path.'/obligations/'.$late, ['status' => 'completed', 'resolution' => 'Synthetic resolution'])->assertOk();
        $reminders->syncOrganization($organization->id);
        $this->actingIn($viewer, $organization);
        $this->getJson($notices.'&unread=1')->assertOk()->assertJsonCount(2, 'data');
        $this->travel(5)->days();
        $this->artisan('notifications:sync')->assertExitCode(0);
        $result = $this->getJson($notices.'&unread=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonFragment(['kind' => 'proc_contract_due'])->assertJsonFragment(['kind' => 'proc_obligation_overdue'])->json('data');
        $id = $result[0]['id'];

        $foreign = Organization::create(['name' => 'Other factory']);
        $foreign->users()->attach($viewer->id, ['role' => 'owner']);
        $this->actingIn($viewer, $foreign);
        $this->getJson($settings)->assertOk()->assertJsonPath('enabled', false);
        $this->getJson($notices)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/notifications/'.$id.'/read')->assertNotFound();

        $this->actingIn($viewer, $organization);
        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'No contract access', 'base_role' => 'employee', 'is_custom' => true,
            'permissions' => json_encode(['reports.view'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $viewer->id)
            ->update(['role' => 'employee', 'workspace_role_id' => $role]);
        WorkspacePermissions::flushCustomCache();
        $this->getJson($settings)->assertForbidden();
        $this->getJson($notices)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/notifications/'.$id.'/read')->assertNotFound();
        $this->getJson('/api/notifications/digest')->assertOk()->assertJsonMissing(['category' => ContractReminders::CATEGORY]);
        $reminders->syncOrganization($organization->id);
        $this->assertSame(0, DB::table('workspace_notifications')->where('category', ContractReminders::CATEGORY)->whereNull('read_at')->count());

        DB::table('memberships')->where('organization_id', $organization->id)->where('user_id', $viewer->id)
            ->update(['role' => 'admin', 'workspace_role_id' => null]);
        WorkspacePermissions::flushCustomCache();
        $this->patchJson($settings, ['enabled' => false, 'obligation_days' => 3])->assertOk()->assertJsonPath('enabled', false);
        $this->travel(1)->days();
        $reminders->syncOrganization($organization->id);
        $this->getJson($notices)->assertOk()->assertJsonCount(0, 'data');
    }

    private function actingIn(User $user, Organization $organization): void
    {
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
    }
}
