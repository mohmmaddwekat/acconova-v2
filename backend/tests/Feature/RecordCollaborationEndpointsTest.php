<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pins the tags, comments, attachments, reminders and party relationships
 * that can be attached to any workspace record.
 */
class RecordCollaborationEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->organization = Organization::create(['name' => 'Collaboration Co']);
        $this->organization->users()->attach($this->owner->id, ['role' => 'owner']);
        $this->actingAs($this->owner)->withSession([OrganizationAccess::SESSION_KEY => $this->organization->id]);
    }

    private function party(string $type = 'company', string $name = 'Acme'): int
    {
        $payload = $type === 'company'
            ? ['type' => 'company', 'company_name' => $name, 'roles' => ['customer']]
            : ['type' => 'person', 'name' => $name, 'roles' => ['customer']];

        return $this->postJson('/api/parties', $payload)->assertCreated()->json('data.id');
    }

    public function test_tags_are_created_once_per_workspace_and_can_be_removed(): void
    {
        $party = $this->party();

        $this->postJson("/api/records/party/{$party}/tags", ['name' => ' VIP Client ', 'color' => '#ff0000'])->assertCreated()->assertExactJson(['ok' => true]);
        $this->postJson("/api/records/party/{$party}/tags", ['name' => 'vip client'])->assertCreated();

        $this->assertSame(1, DB::table('record_tags')->where('slug', 'vip-client')->count());
        $this->assertSame(1, DB::table('record_taggables')->where('record_id', $party)->count());

        $tags = $this->getJson("/api/records/party/{$party}/collaboration")->assertOk()->json('data.tags');
        $this->assertSame(['VIP Client'], array_column($tags, 'name'));
        $this->assertSame('#ff0000', $tags[0]['color']);

        $this->deleteJson("/api/records/party/{$party}/tags/{$tags[0]['id']}")->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame([], $this->getJson("/api/records/party/{$party}/collaboration")->json('data.tags'));
    }

    public function test_comments_notify_mentioned_teammates_and_are_listed_newest_first(): void
    {
        $party = $this->party();
        $teammate = User::factory()->create(['name' => 'Tariq Teammate']);
        $this->organization->users()->attach($teammate->id, ['role' => 'admin']);

        $id = $this->postJson("/api/records/party/{$party}/comments", ['body' => '  Please call @Tariq today  '])
            ->assertCreated()->json('id');
        $this->postJson("/api/records/party/{$party}/comments", ['body' => 'Second note'])->assertCreated();

        $notification = DB::table('workspace_notifications')->where('user_id', $teammate->id)->first();
        $this->assertSame('mention:comment:'.$id.':'.$teammate->id, $notification->event_key);
        $this->assertSame('/app/parties?focus='.$party, $notification->url);
        $this->assertSame(1, DB::table('workspace_notifications')->count());

        $data = $this->getJson("/api/records/party/{$party}/collaboration")->assertOk()->json('data');
        $this->assertSame(['Second note', 'Please call @Tariq today'], array_column($data['comments'], 'body'));
        $this->assertSame('Olivia Owner', $data['comments'][0]['user_name']);
        $this->assertEqualsCanonicalizing(['Olivia Owner', 'Tariq Teammate'], array_column($data['mentionables'], 'name'));
        $this->assertSame([], $data['relationships']);
    }

    public function test_attachments_are_stored_previewed_and_deleted(): void
    {
        $party = $this->party();

        $id = $this->post("/api/records/party/{$party}/attachments", ['file' => UploadedFile::fake()->create('quote.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        $row = DB::table('record_attachments')->find($id);
        Storage::disk('local')->assertExists($row->path);
        $this->assertStringStartsWith("collaboration/{$this->organization->id}/party/{$party}/", $row->path);

        $listed = $this->getJson("/api/records/party/{$party}/collaboration")->json('data.attachments');
        $this->assertSame('quote.pdf', $listed[0]['original_name']);
        $this->assertStringContainsString("/api/records/party/{$party}/attachments/{$id}/preview", $listed[0]['preview_url']);

        $this->get("/api/records/party/{$party}/attachments/{$id}/preview")
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename="quote.pdf"');

        $this->deleteJson("/api/records/party/{$party}/attachments/{$id}")->assertOk();
        Storage::disk('local')->assertMissing($row->path);
        $this->getJson("/api/records/party/{$party}/attachments/{$id}/preview")->assertNotFound();
        $this->deleteJson("/api/records/party/{$party}/attachments/{$id}")->assertNotFound();
    }

    public function test_reminders_belong_to_their_owner_and_can_be_completed(): void
    {
        $party = $this->party();

        $id = $this->postJson("/api/records/party/{$party}/reminders", ['due_at' => now()->addDay()->toDateTimeString(), 'note' => ' Follow up '])
            ->assertCreated()->json('id');
        $this->assertSame('Follow up', DB::table('record_reminders')->find($id)->note);

        $this->assertCount(1, $this->getJson("/api/records/party/{$party}/collaboration")->json('data.reminders'));

        $other = User::factory()->create();
        $this->organization->users()->attach($other->id, ['role' => 'admin']);
        $this->actingAs($other);
        $this->assertSame([], $this->getJson("/api/records/party/{$party}/collaboration")->json('data.reminders'));
        $this->patchJson("/api/records/party/{$party}/reminders/{$id}/complete")->assertOk();
        $this->assertNull(DB::table('record_reminders')->find($id)->completed_at);

        $this->actingAs($this->owner);
        $this->patchJson("/api/records/party/{$party}/reminders/{$id}/complete")->assertOk()->assertExactJson(['ok' => true]);
        $this->assertNotNull(DB::table('record_reminders')->find($id)->completed_at);
        $this->assertSame([], $this->getJson("/api/records/party/{$party}/collaboration")->json('data.reminders'));
    }

    public function test_company_and_person_can_be_linked_and_unlinked(): void
    {
        $company = $this->party('company', 'Acme Ltd');
        $person = $this->party('person', 'Pat Person');
        $otherCompany = $this->party('company', 'Beta Ltd');

        $options = $this->getJson("/api/records/party/{$company}/relationship-options?search=Pat")->assertOk()->json('data');
        $this->assertSame([$person], array_column($options, 'id'));
        $this->assertSame('person', $options[0]['type']);

        $this->postJson("/api/records/party/{$company}/relationships", ['other_party_id' => $person, 'title' => ' CEO ', 'is_primary' => true])
            ->assertCreated()->assertExactJson(['ok' => true]);
        $this->postJson("/api/records/party/{$company}/relationships", ['other_party_id' => $person, 'department' => 'Sales'])->assertCreated();
        $this->assertSame(1, DB::table('party_relationship_links')->count());

        $links = $this->getJson("/api/records/party/{$person}/collaboration")->json('data.relationships');
        $this->assertSame('Acme Ltd', $links[0]['company_name']);
        $this->assertSame('Sales', $links[0]['department']);

        $this->postJson("/api/records/party/{$company}/relationships", ['other_party_id' => $otherCompany])->assertStatus(422);
        $this->postJson("/api/records/party/{$company}/relationships", ['other_party_id' => $company])->assertStatus(422);
        $this->postJson("/api/records/party/{$company}/relationships", [])->assertStatus(422)->assertJsonValidationErrors('other_party_id');

        $this->deleteJson("/api/records/party/{$company}/relationships/{$links[0]['id']}")->assertOk();
        $this->assertSame(0, DB::table('party_relationship_links')->count());
    }

    public function test_invalid_input_unknown_types_and_other_workspaces_are_rejected(): void
    {
        $party = $this->party();

        $this->postJson("/api/records/party/{$party}/tags", [])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson("/api/records/party/{$party}/comments", ['body' => ''])->assertStatus(422);
        $this->postJson("/api/records/party/{$party}/reminders", ['due_at' => now()->subDay()->toDateTimeString()])->assertStatus(422);
        $this->postJson("/api/records/party/{$party}/attachments", ['file' => UploadedFile::fake()->create('run.exe', 5)])->assertStatus(422);
        $this->getJson("/api/records/spaceship/{$party}/collaboration")->assertNotFound();
        $this->getJson('/api/records/party/999999/collaboration')->assertNotFound();

        $stranger = User::factory()->create();
        $foreign = Organization::create(['name' => 'Other Co']);
        $foreign->users()->attach($stranger->id, ['role' => 'owner']);
        $this->actingAs($stranger)->withSession([OrganizationAccess::SESSION_KEY => $foreign->id]);
        $this->getJson("/api/records/party/{$party}/collaboration")->assertNotFound();
        $this->postJson("/api/records/party/{$party}/comments", ['body' => 'hello'])->assertNotFound();
    }
}
