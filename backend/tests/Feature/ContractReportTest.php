<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ContractReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_cohort_expiry_obligations_currency_and_exports_are_tenant_scoped(): void
    {
        [$owner, $org, $supplier] = $this->workspace('Report workspace');
        $from = today()->subDays(7)->toDateString();
        $to = today()->addDays(30)->toDateString();
        $ils = $this->contract($org, $supplier, '=Synthetic', 'ILS', 120, 'active', today()->addDays(5)->toDateString());
        $usd = $this->contract($org, $supplier, 'Foreign currency', 'USD', 50, 'active', today()->subDay()->toDateString());
        $this->contract($org, $supplier, 'Cancelled', 'ILS', 900, 'cancelled', today()->addDays(2)->toDateString());
        $far = $this->contract($org, $supplier, 'Long contract', 'ILS', 1000, 'draft', today()->addDays(90)->toDateString());
        foreach ([[$ils, 'pending'], [$ils, 'completed'], [$usd, 'waived'], [$far, 'pending']] as [$id, $status]) {
            DB::table('procurement_contract_obligations')->insert([
                'organization_id' => $org->id, 'contract_id' => $id, 'title' => 'Synthetic obligation',
                'due_on' => today()->subDay()->toDateString(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $path = '/api/reports/procurement-contracts';
        $period = '?from='.$from.'&to='.$to;
        $report = $this->getJson($path.$period)->assertOk()
            ->assertJsonPath('data.totals.contracts', 3)
            ->assertJsonPath('data.totals.renewal_due', 2)
            ->assertJsonPath('data.totals.expired_active', 1)
            ->assertJsonPath('data.totals.overdue_active', 1)
            ->assertJsonPath('data.totals.due_in_period', 3)
            ->assertJsonPath('data.totals.completed_due', 1)
            ->assertJsonPath('data.totals.waived_due', 1)->json('data');
        $amounts = collect($report['currencies']);
        $this->assertEquals(120, $amounts->where('currency', 'ILS')->where('status', 'active')->first()['value']);
        $this->assertEquals(50, $amounts->where('currency', 'USD')->where('status', 'active')->first()['value']);
        $this->assertEquals(900, $amounts->where('status', 'cancelled')->first()['value']);
        $this->getJson($path.$period.'&basis=obligation_due')->assertOk()->assertJsonPath('data.totals.contracts', 3)->assertJsonPath('data.totals.due_in_period', 4);
        $this->getJson($path.$period.'&status=active&currency=USD&supplier_id='.$supplier)->assertOk()->assertJsonPath('data.rows.0.id', $usd)->assertJsonCount(1, 'data.rows');
        $this->getJson($path.$period.'&basis=portfolio')->assertOk()
            ->assertJsonPath('data.totals.contracts', 4)
            ->assertJsonPath('data.totals.overdue_active', 1);
        $this->getJson($path.$period.'&basis=portfolio&status=active')->assertOk()
            ->assertJsonPath('data.totals.contracts', 2);
        $this->getJson($path.$period.'&basis=unknown')->assertUnprocessable();

        $export = $this->get($path.'/export'.$period)->assertOk()->assertDownload('procurement-contracts-'.$from.'-'.$to.'.csv')->streamedContent();
        $this->assertStringContainsString("'=Synthetic", $export);
        $this->assertStringContainsString('USD', $export);
        $this->assertStringNotContainsString('Long contract', $export);

        [$foreign, $other, $otherSupplier] = $this->workspace('Foreign workspace');
        $this->contract($other, $otherSupplier, 'Private foreign', 'ILS', 9999, 'active', today()->addDays(5)->toDateString());
        $this->getJson($path.$period.'&supplier_id='.$supplier)->assertOk()->assertJsonPath('data.totals.contracts', 0);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);
        $this->getJson($path.$period)->assertOk()->assertJsonPath('data.totals.contracts', 3)->assertJsonMissing(['title' => 'Private foreign']);
        $employee = User::factory()->create();
        $org->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);
        $this->getJson($path.$period)->assertForbidden();
        $this->get($path.'/export'.$period)->assertForbidden();
    }

    private function contract(Organization $org, int $supplier, string $title, string $currency, int $amount, string $status, string $end): int
    {
        return DB::table('procurement_contracts')->insertGetId([
            'organization_id' => $org->id, 'supplier_id' => $supplier, 'title' => $title, 'number' => 'CTR-'.uniqid(),
            'currency' => $currency, 'value' => $amount, 'status' => $status, 'notice_days' => 10,
            'starts_on' => today()->subDays(10)->toDateString(), 'ends_on' => $end,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function workspace(string $name): array
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => $name]);
        $org->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);
        $supplier = (int) $this->postJson('/api/parties', [
            'type' => 'company', 'company_name' => $name.' supplier', 'roles' => ['supplier'],
        ])->assertCreated()->json('data.id');

        return [$owner, $org, $supplier];
    }
}
