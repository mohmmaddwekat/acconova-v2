<?php

namespace App\Actions\Collaboration;

use App\Models\Party;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class LinkPartyRelationship
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Link a person to a company (either side may be the given party).
     *
     * @param  array{other_party_id: int, title?: ?string, department?: ?string, is_primary?: bool}  $data
     */
    public function execute(Party $party, array $data): void
    {
        $other = Party::query()->findOrFail((int) $data['other_party_id']);

        abort_if($other->id === $party->id, 422);

        $person = $party->type->value === 'company' ? $other : $party;
        $company = $party->type->value === 'company' ? $party : $other;

        abort_unless(
            $person->type->value === 'person' && $company->type->value === 'company',
            422,
            'Relationship links must connect a person to a company.',
        );

        $organizationId = $this->tenant->id();

        if (($data['is_primary'] ?? false) === true) {
            DB::table('party_relationship_links')
                ->where('organization_id', $organizationId)
                ->where('person_party_id', $person->id)
                ->update(['is_primary' => false, 'updated_at' => now()]);
        }

        DB::table('party_relationship_links')->updateOrInsert(
            [
                'organization_id' => $organizationId,
                'person_party_id' => $person->id,
                'company_party_id' => $company->id,
            ],
            [
                'title' => isset($data['title']) ? trim((string) $data['title']) : null,
                'department' => isset($data['department']) ? trim((string) $data['department']) : null,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
