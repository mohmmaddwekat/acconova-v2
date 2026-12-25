<?php

namespace App\Queries\AI;

use App\Models\User;
use App\Services\AI\BusinessAdvisorSnapshot;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class BusinessAdvisorReviewQuery
{
    public function __construct(private BusinessAdvisorSnapshot $snapshot) {}

    /**
     * The saved reviews of the signed-in user inside the active workspace.
     */
    public function forUser(User $user): Builder
    {
        return DB::table('business_advisor_reviews')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('user_id', $user->id);
    }

    /**
     * Return the newest reviews whose evidence sources the user may still see.
     *
     * @return array{data: Collection<int, object>, truncated: bool}
     */
    public function history(User $user): array
    {
        $rows = $this->forUser($user)->orderByDesc('id')->limit(101)->get([
            'id', 'period_from', 'period_to', 'focus', 'language', 'source_manifest', 'created_at',
        ]);

        $visible = $rows->take(100)
            ->filter(fn (object $row): bool => $this->allowsSources($user, json_decode($row->source_manifest, true) ?? []))
            ->map(function (object $row): object {
                unset($row->source_manifest);

                return $row;
            })
            ->values();

        return ['data' => $visible, 'truncated' => $rows->count() > 100];
    }

    /**
     * Load one saved review and its decrypted payload, aborting unless every
     * evidence source is still permitted for the user.
     *
     * @return array{0: object, 1: array<string, mixed>}
     */
    public function open(User $user, int $review, bool $lock = false): array
    {
        $query = $this->forUser($user)->where('id', $review);

        if ($lock) {
            $query->lockForUpdate();
        }

        $row = $query->first();
        abort_unless($row, 404);
        abort_unless($this->allowsSources($user, json_decode($row->source_manifest, true) ?? []), 403);

        $payload = json_decode(Crypt::decryptString($row->encrypted_payload), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($this->allowsSources($user, self::manifestOf($payload['evidence']['blocks'])), 403);

        return [$row, $payload];
    }

    /**
     * @param  array<int, mixed>  $manifest
     */
    public function allowsSources(User $user, array $manifest): bool
    {
        if ($manifest === []) {
            return false;
        }

        foreach ($manifest as $source) {
            if (! is_array($source) || ! $this->snapshot->allowsSavedSource($user, $source)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return list<array{key: mixed, source: mixed}>
     */
    public static function manifestOf(array $blocks): array
    {
        return array_map(fn (array $block): array => ['key' => $block['key'], 'source' => $block['source']], $blocks);
    }
}
