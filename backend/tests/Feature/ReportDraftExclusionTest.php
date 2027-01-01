<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\FinancialDocument;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportDraftExclusionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_can_leave_drafts_out_of_the_totals(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Report workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        foreach ([['draft', '100', 'S-1'], ['issued', '200', 'S-2']] as [$status, $total, $number]) {
            FinancialDocument::create([
                'kind' => 'sale_invoice', 'number' => $number, 'status' => $status, 'issue_date' => '2026-05-10',
                'currency' => 'ILS', 'total' => $total, 'paid_total' => '0', 'balance_due' => $total, 'credit_total' => '0',
            ]);
        }

        $this->getJson('/api/finance/documents?kind=sale_invoice&exclude_drafts=1')
            ->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('summary.total', '200.0000');

        // The invoice list itself still shows the draft.
        $this->getJson('/api/finance/documents?kind=sale_invoice')
            ->assertOk()
            ->assertJsonPath('summary.count', 2);
    }

    public function test_overdue_drilldown_matches_the_summary_and_cashflow_separates_currencies(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Report details']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        // Keep this month-boundary scenario deterministic across CI dates and time zones.
        $this->travelTo(now()->setDate(2026, 10, 15)->startOfDay());
        $due = today()->subDay();
        foreach ([
            ['S-1', 'sale_invoice', 'issued', 'USD', 8, $due],
            ['S-2', 'sale_invoice', 'partially_paid', 'ILS', 10, $due],
            ['P-1', 'purchase_invoice', 'issued', 'USD', 3, $due],
            ['S-3', 'sale_invoice', 'draft', 'ILS', 40, $due],
            ['S-4', 'sale_invoice', 'issued', 'ILS', 60, today()],
        ] as [$number, $kind, $status, $currency, $amount, $date]) {
            FinancialDocument::create([
                'kind' => $kind, 'number' => $number, 'status' => $status, 'issue_date' => $due,
                'due_date' => $date, 'currency' => $currency, 'total' => $amount,
                'balance_due' => $amount, 'paid_total' => 0, 'credit_total' => 0,
            ]);
        }

        $endpoint = '/api/finance/documents?kind=sale_invoice';
        $this->getJson($endpoint)->assertOk()->assertJsonPath('summary.overdue', 2)
            ->assertJsonFragment(['currency' => 'USD', 'amount' => '8.0000'])
            ->assertJsonFragment(['currency' => 'ILS', 'amount' => '10.0000']);
        $this->getJson($endpoint.'&overdue_only=1')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['number' => 'S-1'])->assertJsonFragment(['number' => 'S-2']);

        $this->getJson('/api/business-pulse/cashflow?month='.$due->format('Y-m'))->assertOk()
            ->assertJsonFragment(['currency' => 'USD', 'incoming' => '8.0000', 'outgoing' => '3.0000', 'net' => '5.0000'])
            ->assertJsonFragment(['currency' => 'ILS', 'incoming' => '10.0000', 'outgoing' => '0.0000', 'net' => '10.0000']);
    }

    public function test_builder_totals_cover_every_matching_record_not_just_the_first_thousand(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Builder totals workspace']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->actingAs($user)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $rows = [];

        foreach (range(1, 1001) as $index) {
            $rows[] = [
                'organization_id' => $organization->id, 'kind' => 'sale_invoice', 'number' => 'S-'.$index, 'status' => 'issued',
                'issue_date' => '2026-05-10', 'currency' => 'ILS', 'total' => '10', 'paid_total' => '0', 'balance_due' => '10',
                'credit_total' => '0', 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('financial_documents')->insert($chunk);
        }

        $definition = ['dataset' => 'sales_invoices', 'columns' => ['number', 'status', 'total'], 'sort_by' => 'number', 'sort_direction' => 'asc'];

        $this->postJson('/api/report-builder/run', $definition)
            ->assertOk()
            ->assertJsonCount(1000, 'data.rows')
            ->assertJsonPath('data.limited', true)
            ->assertJsonPath('data.total_count', 1001)
            ->assertJsonPath('data.totals.total', '10010.0000');

        $this->postJson('/api/report-builder/run', [...$definition, 'group_by' => 'status'])
            ->assertOk()
            ->assertJsonPath('data.groups.0.count', 1001)
            ->assertJsonPath('data.groups.0.totals.total', '10010.0000');
    }
}
