<?php

namespace App\Actions\Collaboration;

use App\Models\User;
use App\Services\Collaboration\CollaborationRecordResolver;
use App\Services\Collaboration\MentionNotifier;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AddRecordComment
{
    public function __construct(
        private TenantContext $tenant,
        private MentionNotifier $mentions,
        private CollaborationRecordResolver $records,
    ) {}

    /**
     * Save the comment and notify the teammates it @mentions.
     *
     * @return int the new comment id
     */
    public function execute(User $author, string $type, Model $record, string $body): int
    {
        $body = trim($body);
        $organizationId = $this->tenant->id();

        $id = DB::table('record_comments')->insertGetId([
            'organization_id' => $organizationId,
            'record_type' => $type,
            'record_id' => $record->getKey(),
            'user_id' => $author->id,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->mentions->notify(
            $organizationId,
            $author,
            $body,
            'comment:'.$id,
            $this->records->recordUrl($type, (int) $record->getKey()),
        );

        return $id;
    }
}
