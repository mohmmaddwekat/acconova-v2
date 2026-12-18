<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ChequeRegisterReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_groups_current_face_values_by_currency_direction_and_status(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Synthetic register']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        $foreign = Organization::create(['name' => 'Foreign register']);

        $this->movement($organization, 'IN-1', ['amount' => '100.1234', 'check_due_date' => '2026-12-01', 'check_number' => '=2+5', 'branch_label' => 'Factory A']);
        $this->movement($organization, 'IN-2', ['amount' => '10.0001', 'check_due_date' => '2026-12-18']);
        $this->movement($organization, 'USD-1', ['currency' => 'USD', 'amount' => '20', 'check_due_date' => '2026-12-31']);
        $this->movement($organization, 'OUT-1', ['direction' => 'outgoing', 'amount' => '50', 'check_status' => 'cleared']);
        $this->movement($organization, 'RETURN-1', ['amount' => '30', 'check_status' => 'bounced', 'check_due_date' => '2026-11-15', 'check_returned_on' => '2026-12-18']);
        $this->movement($organization, 'UNKNOWN-1', ['check_due_date' => null, 'check_status' => null, 'amount' => '5']);
        $this->movement($organization, 'JAN-1', ['check_due_date' => '2027-01-01']);
        $this->movement($organization, 'DRAFT-1', ['status' => 'draft']);
        $this->movement($organization, 'CASH-1', ['method' => 'cash']);
        $this->movement($foreign, 'FOREIGN-1', ['amount' => '999999']);

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $api = '/api/finance/returned-cheques';
        $query = $api.'?report=1&status=all&date_basis=due&from=2026-12-01&to=2026-12-31';
        $result = $this->getJson($query)->assertOk()->assertJsonPath('data.total', 4)->assertJsonPath('can_report', true);
        $summary = collect($result->json('summary'));
        $this->assertCount(3, $summary);
        $ils = $summary->first(fn (array $row): bool => $row['currency'] === 'ILS' && $row['direction'] === 'incoming');
        $this->assertSame(110.1235, (float) $ils['total']);
        $this->assertSame(2, (int) $ils['row_count']);
        $this->assertSame(20.0, (float) $summary->firstWhere('currency', 'USD')['total']);
        $this->assertSame(50.0, (float) $summary->firstWhere('direction', 'outgoing')['total']);

        $this->getJson($query.'&branch=Factory+A')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.number', 'IN-1');
        $this->getJson($query.'&currency=USD')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.number', 'USD-1');
        $this->getJson($api.'?report=1&status=overdue')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.number', 'IN-1');
        $this->getJson($api.'?report=1&status=returned&date_basis=returned&to=2026-12-18')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.number', 'RETURN-1');
        $this->getJson($api.'?report=1&status=unknown')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.number', 'UNKNOWN-1');
        $this->getJson($api.'?report=1&from=2026-12-18&to=2026-12-01')->assertUnprocessable();

        $export = $this->get($query.'&format=csv&lang=en')->assertOk()->assertDownload('cheque-register.csv')->streamedContent();
        $this->assertStringContainsString('IN-1', $export);
        $this->assertStringContainsString("'=2+5", $export);
        $this->assertStringContainsString('USD-1', $export);
        $this->assertStringNotContainsString('FOREIGN-1', $export);
        $this->assertStringNotContainsString('DRAFT-1', $export);
        $this->assertStringNotContainsString('RETURN-1', $export);
        $this->assertDatabaseCount('cash_movements', 10);

        // The original picker continues working without report filters.
        $this->getJson($api.'?status=available&q=IN-1')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson($api.'?status=all&format=csv')->assertForbidden();

        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($query)->assertForbidden();
        $this->get($query.'&format=csv')->assertForbidden();
    }

    private function movement(Organization $organization, string $number, array $changes): void
    {
        DB::table('cash_movements')->insert(array_replace([
            'organization_id' => $organization->id, 'number' => $number, 'direction' => 'incoming', 'status' => 'posted',
            'category' => 'customer_receipt', 'amount' => '10', 'currency' => 'ILS', 'movement_date' => '2026-11-01',
            'method' => 'check', 'check_status' => 'pending', 'check_due_date' => '2026-12-18',
            'created_at' => now(), 'updated_at' => now(),
        ], $changes));
    }
}
