<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TenderOfferDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_offer_attachment_is_atomic_encrypted_and_not_visible_until_a_valid_close(): void
    {
        [$owner, $organization, $supplier] = $this->workspace('Synthetic factory');
        $api = '/api/procurement/tenders';
        $id = $this->tender();
        $path = $api.'/'.$id;
        $tokenPath = parse_url($this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url'), PHP_URL_PATH);
        $invitation = (int) DB::table('procurement_tender_invitations')->where('tender_id', $id)->value('id');
        $attachmentPath = $path.'/offers/'.$invitation.'/attachment';
        $this->postJson($path.'/publish')->assertOk();
        $proposal = ['unit_prices' => ['10'], 'technical' => 'Synthetic technical offer', 'delivery_days' => 3, 'warranty_months' => 1, 'payment_terms' => 'Synthetic terms'];
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Note (PRIVATE-SYNTHETIC-OFFER) >>\nendobj\n%%EOF\n";

        // Spoofed content cannot finalize the offer or create a document.
        $this->post($tokenPath, $proposal + ['attachment' => UploadedFile::fake()->createWithContent('spoof.pdf', '<html>not PDF</html>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseHas('procurement_tender_invitations', ['id' => $invitation, 'submitted_at' => null]);
        $this->assertDatabaseCount('procurement_tender_offer_documents', 0);

        $this->app['auth']->guard()->logout();
        $this->post($tokenPath, $proposal + ['attachment' => UploadedFile::fake()->createWithContent('private-synthetic.pdf', $pdf)], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.submitted', true)->assertDontSee('PRIVATE-SYNTHETIC-OFFER');
        $document = DB::table('procurement_tender_offer_documents')->where('invitation_id', $invitation)->first();
        $this->assertNotNull($document);
        $this->assertStringNotContainsString('PRIVATE-SYNTHETIC-OFFER', $document->ciphertext);
        $this->assertStringEndsWith($pdf, Crypt::decryptString($document->ciphertext));
        $this->get($tokenPath)->assertOk()->assertDontSee('private-synthetic.pdf')->assertDontSee('PRIVATE-SYNTHETIC-OFFER');
        $this->post($tokenPath, $proposal + ['attachment' => UploadedFile::fake()->createWithContent('replacement.pdf', $pdf)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('procurement_tender_offer_documents', 1);

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.attachment_available', false)->assertJsonPath('data.0.offers.0.proposal', null)
            ->assertDontSee('PRIVATE-SYNTHETIC-OFFER')->assertDontSee('ciphertext');
        $this->get($attachmentPath)->assertNotFound();
        $this->postJson($path.'/close')->assertUnprocessable();
        $this->travel(2)->days();
        $this->get($attachmentPath)->assertNotFound();
        $this->postJson($path.'/close')->assertOk();
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.attachment_available', true)->assertDontSee('ciphertext');
        $this->get($attachmentPath)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Referrer-Policy', 'no-referrer')->assertContent($pdf);
        $this->assertDatabaseHas('procurement_tender_offer_document_accesses', ['organization_id' => $organization->id, 'document_id' => $document->id, 'actor_id' => $owner->id]);

        // Authenticated ciphertext is bound to the original tenant, tender and invitation.
        DB::table('procurement_tender_offer_documents')->where('id', $document->id)->update(['ciphertext' => Crypt::encryptString('wrong-binding'.$pdf)]);
        $this->get($attachmentPath)->assertConflict();
        $this->assertDatabaseCount('procurement_tender_offer_document_accesses', 1);
        DB::table('procurement_tender_offer_documents')->where('id', $document->id)->update(['ciphertext' => $document->ciphertext]);

        $role = DB::table('workspace_roles')->insertGetId([
            'organization_id' => $organization->id, 'name' => 'Tender viewer without document access', 'base_role' => 'employee',
            'is_custom' => true, 'permissions' => json_encode(['finance.tenders.view'], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reader = User::factory()->create();
        $organization->users()->attach($reader->id, ['role' => 'employee', 'workspace_role_id' => $role]);
        $this->actingAs($reader)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.attachment_available', false);
        $this->get($attachmentPath)->assertForbidden();
        $this->workspace('Other synthetic factory');
        $this->get($attachmentPath)->assertNotFound();
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->postJson($path.'/cancel')->assertOk();
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.offers.0.attachment_available', false);
        $this->get($attachmentPath)->assertNotFound();
    }

    private function workspace(string $name): array
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => $name]);
        $org->users()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $org->id]);
        $supplier = (int) $this->postJson('/api/parties', ['type' => 'company', 'company_name' => $name.' supplier', 'roles' => ['supplier']])->assertCreated()->json('data.id');

        return [$owner, $org, $supplier];
    }

    private function tender(): int
    {
        return (int) $this->postJson('/api/procurement/tenders', [
            'type' => 'rfp', 'title' => 'Synthetic equipment', 'requirements' => 'Install equipment',
            'deadline' => today()->toDateString(), 'sealed' => true,
            'items' => [['description' => 'Equipment', 'quantity' => '2']],
            'weights' => ['price' => 40, 'technical' => 30, 'delivery' => 20, 'warranty' => 10],
        ])->assertCreated()->json('data.id');
    }
}
