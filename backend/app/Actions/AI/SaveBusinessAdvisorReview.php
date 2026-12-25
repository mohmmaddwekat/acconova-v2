<?php

namespace App\Actions\AI;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SaveBusinessAdvisorReview
{
    public function __construct(private AuditBusinessAdvisorReview $audit) {}

    /**
     * Store the encrypted review together with its audit event.
     *
     * @param  array<string, mixed>  $evidence
     * @param  list<array{key: mixed, source: mixed}>  $manifest
     * @param  array<string, mixed>  $payload
     */
    public function execute(User $user, array $evidence, string $language, array $manifest, array $payload): int
    {
        return DB::transaction(function () use ($user, $evidence, $language, $manifest, $payload): int {
            $id = (int) DB::table('business_advisor_reviews')->insertGetId([
                'organization_id' => app(TenantContext::class)->id(),
                'user_id' => $user->id,
                'period_from' => $evidence['from'],
                'period_to' => $evidence['to'],
                'focus' => $evidence['focus'],
                'language' => $language,
                'source_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR),
                'encrypted_payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                'created_at' => now(),
            ]);

            $this->audit->execute($user, $id, 'created');

            return $id;
        });
    }
}
