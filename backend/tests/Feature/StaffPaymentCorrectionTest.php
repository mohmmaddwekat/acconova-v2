<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffPaymentCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private int $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        $organization = Organization::create(['name' => 'Payment corrections']);
        $organization->users()->attach($owner->id, ['role' => 'owner']);
        app(TenantContext::class)->set($organization, OrganizationRole::Owner);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);

        $this->staff = $this->postJson('/api/staff', [
            'name' => 'Worker', 'basis' => 'month', 'rate' => '3000',
            'monthly_allowance' => '0', 'started_on' => now()->subMonths(3)->toDateString(),
        ])->assertCreated()->json('data.id');
    }

    private function payment(?string $notes): int
    {
        $this->postJson('/api/staff/'.$this->staff.'/entries', array_filter([
            'request_id' => (string) Str::uuid(),
            'kind' => 'payment',
            'occurred_on' => now()->toDateString(),
            'amount' => '700',
            'notes' => $notes,
        ], fn ($value) => $value !== null))->assertCreated();

        return (int) DB::table('staff_entries')->where('staff_member_id', $this->staff)->where('kind', 'payment')->value('id');
    }

    public function test_a_payment_can_be_edited_even_when_its_note_is_empty_or_cleared(): void
    {
        $entry = $this->payment(null);

        $this->patchJson('/api/staff/'.$this->staff.'/entries/'.$entry, [
            'reason' => 'Fix amount',
            'amount' => '800.0000',
            'notes' => '',
        ])->assertOk();

        $this->assertEqualsWithDelta(-800.0000, (float) DB::table('staff_entries')->where('id', $entry)->value('amount'), 0.0001);

        $withNote = $this->payment('Original note');
        $this->patchJson('/api/staff/'.$this->staff.'/entries/'.$withNote, [
            'reason' => 'Clear note',
            'amount' => '900',
            'notes' => '',
        ])->assertOk();

        $this->assertNull(DB::table('staff_entries')->where('id', $withNote)->value('notes'));
    }
}
