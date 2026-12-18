<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Enums\ProductType;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductionRecipe;
use App\Models\ProductionRecipeComponent;
use App\Models\ProductionRecipeOption;
use App\Services\Production\ProductCostRefresher;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCostRefresherTest extends TestCase
{
    use RefreshDatabase;

    public function test_costs_follow_the_latest_purchase_prices_and_stay_put_when_nothing_changed(): void
    {
        $organization = Organization::create(['name' => 'Costs workspace']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);

        $resin = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Resin', 'unit' => 'kg', 'unit_price' => 0, 'cost_price' => 5, 'tax_rate' => 0]);
        $bottle = Product::create(['type' => ProductType::Product, 'name' => 'Bottle', 'unit' => 'pc', 'unit_price' => 20, 'cost_price' => 0, 'tax_rate' => 0]);
        $recipe = ProductionRecipe::create(['product_id' => $bottle->id, 'version' => 1, 'is_active' => true]);
        $component = ProductionRecipeComponent::create(['production_recipe_id' => $recipe->id, 'name' => 'Resin', 'position' => 1]);
        ProductionRecipeOption::create(['production_recipe_component_id' => $component->id, 'raw_material_id' => $resin->id, 'quantity_per_unit' => '2', 'is_default' => true, 'position' => 1]);

        $today = CarbonImmutable::parse('2026-06-15');
        $this->purchase($resin, $today->subDays(10)->toDateString(), 100, 10);
        $this->purchase($resin, $today->subDays(5)->toDateString(), 100, 14);

        $refresher = app(ProductCostRefresher::class);

        $this->assertSame(1, $refresher->refresh($today)['materials']);
        $this->assertEquals(12, $resin->fresh()->cost_price);

        $this->purchase($resin, $today->toDateString(), 200, 18);

        $this->assertSame(1, $refresher->refresh($today)['materials']);
        $this->assertEquals(15, $resin->fresh()->cost_price);
        $this->assertSame(0, $refresher->refresh($today)['materials']);
    }

    public function test_material_cost_refresh_refuses_unknown_units_estimates_and_other_currencies(): void
    {
        $organization = Organization::create(['name' => 'Evidence costs workspace']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $resin = Product::create(['type' => ProductType::RawMaterial, 'name' => 'Resin', 'unit' => 'kg', 'unit_price' => 0, 'cost_price' => 5, 'tax_rate' => 0]);
        $today = CarbonImmutable::parse('2026-06-15');
        $this->purchase($resin, $today->toDateString(), 10, 80, unit: 'box');
        $this->purchase($resin, $today->toDateString(), 10, 90, currency: 'USD');
        $refresher = app(ProductCostRefresher::class);
        $this->assertSame(0, $refresher->refresh($today)['materials']);
        $this->assertEquals(5, $resin->fresh()->cost_price);

        $this->purchase($resin, $today->toDateString(), 10, 10, unit: null);
        $this->purchase($resin, $today->toDateString(), 10, 11, priceStatus: 'estimated');
        $this->assertSame(0, $refresher->refresh($today)['materials']);
        $this->assertEquals(5, $resin->fresh()->cost_price);
    }

    private function purchase(Product $product, string $date, float $quantity, float $price, ?string $unit = 'kg', string $currency = 'ILS', string $priceStatus = 'final'): void
    {
        $partyId = DB::table('parties')->insertGetId(['organization_id' => app(TenantContext::class)->id(), 'type' => 'company', 'company_name' => 'Supplier', 'created_at' => now(), 'updated_at' => now()]);
        $document = FinancialDocument::create([
            'party_id' => $partyId, 'kind' => 'purchase_invoice', 'number' => 'P-'.uniqid(), 'status' => 'issued', 'issue_date' => $date,
            'currency' => $currency, 'total' => (string) ($quantity * $price), 'paid_total' => '0', 'balance_due' => (string) ($quantity * $price), 'credit_total' => '0',
        ]);

        FinancialDocumentLine::create([
            'financial_document_id' => $document->id, 'product_id' => $product->id, 'description' => $product->name,
            'unit_snapshot' => $unit, 'price_status' => $priceStatus, 'quantity' => (string) $quantity, 'unit_price' => (string) $price,
            'line_subtotal' => (string) ($quantity * $price), 'line_discount' => '0',
        ]);
    }
}
