<?php

namespace App\Actions\Collaboration;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RemoveRecordTag
{
    public function __construct(private TenantContext $tenant) {}

    public function execute(string $type, Model $record, int $tagId): void
    {
        DB::table('record_taggables')
            ->where('organization_id', $this->tenant->id())
            ->where('record_type', $type)
            ->where('record_id', $record->getKey())
            ->where('record_tag_id', $tagId)
            ->delete();
    }
}
