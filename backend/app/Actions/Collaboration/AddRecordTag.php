<?php

namespace App\Actions\Collaboration;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AddRecordTag
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Tag the record, creating the workspace tag when it does not exist yet.
     */
    public function execute(string $type, Model $record, string $name, ?string $color): void
    {
        $organizationId = $this->tenant->id();
        $name = trim($name);
        $slug = Str::slug($name);

        if ($slug === '') {
            $slug = Str::lower(preg_replace('/\s+/u', '-', $name) ?: $name);
        }

        $tagId = DB::table('record_tags')
            ->where('organization_id', $organizationId)
            ->where('slug', $slug)
            ->value('id');

        if (! $tagId) {
            $tagId = DB::table('record_tags')->insertGetId([
                'organization_id' => $organizationId,
                'name' => $name,
                'slug' => $slug,
                'color' => $color,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('record_taggables')->insertOrIgnore([
            'organization_id' => $organizationId,
            'record_tag_id' => $tagId,
            'record_type' => $type,
            'record_id' => $record->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
