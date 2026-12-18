<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class TenderDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_tender_documents_are_versioned_and_only_explicit_supplier_documents_are_exposed_to_valid_invitation(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        [$owner, $organization, $supplier] = $this->workspace('Factory');
        $api = '/api/procurement/tenders';
        $this->patchJson($api.'/policy', ['publish_required' => true, 'award_required' => false, 'reason' => 'Review package'])->assertOk();
        $id = $this->tender();
        $second = $this->tender();
        $path = $api.'/'.$id;
        $link = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $secondLink = $this->postJson($api.'/'.$second.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $portal = parse_url($link, PHP_URL_PATH);
        $otherPortal = parse_url($secondLink, PHP_URL_PATH);
        $approval = $this->postJson($path.'/publish', ['reason' => 'Ready to publish'])->assertAccepted()->json('data.id');
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $this->post($path.'/documents', ['file' => UploadedFile::fake()->createWithContent('spoof.pdf', '<html>not PDF</html>'), 'visibility' => 'suppliers'], ['Accept' => 'application/json'])->assertUnprocessable();
        $private = $this->upload($path, 'internal.pdf', $pdf, 'internal');
        $shared = $this->upload($path, 'specification.pdf', $pdf, 'suppliers');
        $archived = $this->upload($path, 'old-specification.pdf', $pdf, 'suppliers');
        $this->assertDatabaseHas('procurement_tender_approvals', ['id' => $approval, 'status' => 'superseded']);
        $newApproval = $this->postJson($path.'/publish', ['reason' => 'Review revised package'])->assertAccepted()->json('data.id');
        $this->patchJson($path.'/documents/'.$archived.'/archive', ['reason' => 'Replaced'])->assertOk();
        $this->assertDatabaseHas('procurement_tender_approvals', ['id' => $newApproval, 'status' => 'superseded']);
        $row = DB::table('procurement_tender_documents')->where('id', $shared)->first();
        Storage::disk('local')->assertExists($row->storage_path);
        Storage::disk('public')->assertMissing($row->storage_path);
        $this->getJson($path.'/documents')->assertOk()->assertJsonCount(3, 'data')->assertJsonMissingPath('data.0.storage_path');
        $this->get($path.'/documents/'.$private)->assertOk()->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($api.'/'.$second.'/documents/'.$private)->assertNotFound();
        $this->get($portal.'/documents/'.$shared)->assertNotFound();

        $this->patchJson($api.'/policy', ['publish_required' => false, 'award_required' => false, 'reason' => 'Test policy change'])->assertOk();
        $this->postJson($path.'/publish')->assertOk();
        $this->postJson($api.'/'.$second.'/publish')->assertOk();
        $this->post($path.'/documents', ['file' => UploadedFile::fake()->createWithContent('late.pdf', $pdf), 'visibility' => 'suppliers'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->patchJson($path.'/documents/'.$shared.'/archive', ['reason' => 'Late edit'])->assertUnprocessable();

        $this->app['auth']->guard()->logout();
        $this->get($portal)->assertOk()->assertSee('specification.pdf')->assertDontSee('internal.pdf')->assertDontSee('old-specification.pdf');
        $this->get($portal.'/documents/'.$shared)->assertOk()->assertDownload('tender-document-'.$shared.'.pdf')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($portal.'/documents/'.$private)->assertNotFound();
        $this->get($portal.'/documents/'.$archived)->assertNotFound();
        $this->get($otherPortal.'/documents/'.$shared)->assertNotFound();
        Storage::disk('local')->put($row->storage_path, 'tampered');
        $this->get($portal.'/documents/'.$shared)->assertConflict();

        $this->actingAs($owner)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $renewed = $this->postJson($path.'/invite', ['supplier_id' => $supplier])->assertCreated()->json('data.url');
        $this->get($portal.'/documents/'.$shared)->assertNotFound();
        Storage::disk('local')->put($row->storage_path, $pdf);
        $this->get(parse_url($renewed, PHP_URL_PATH).'/documents/'.$shared)->assertOk();
        $this->travel(2)->days();
        $this->get(parse_url($renewed, PHP_URL_PATH).'/documents/'.$shared)->assertNotFound();

        $this->workspace('Foreign factory');
        $this->getJson($path.'/documents')->assertNotFound();
        $this->get($path.'/documents/'.$shared)->assertNotFound();
        $employee = User::factory()->create();
        $organization->users()->attach($employee->id, ['role' => 'employee']);
        $this->actingAs($employee)->withSession([OrganizationAccess::SESSION_KEY => $organization->id]);
        $this->getJson($path.'/documents')->assertForbidden();
    }

    private function upload(string $path, string $name, string $pdf, string $visibility): int
    {
        return (int) $this->post($path.'/documents', ['file' => UploadedFile::fake()->createWithContent($name, $pdf), 'visibility' => $visibility], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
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
            'type' => 'rfp', 'title' => 'Machine', 'requirements' => 'Install equipment',
            'deadline' => today()->toDateString(), 'sealed' => true,
            'items' => [['description' => 'Equipment', 'quantity' => '2']],
            'weights' => ['price' => 40, 'technical' => 30, 'delivery' => 20, 'warranty' => 10],
        ])->assertCreated()->json('data.id');
    }
}
