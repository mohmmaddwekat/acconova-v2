<?php

namespace App\Actions\Collaboration;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateRecordReminder
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return int the new reminder id
     */
    public function execute(User $user, string $type, Model $record, string $dueAt, ?string $note): int
    {
        return DB::table('record_reminders')->insertGetId([
            'organization_id' => $this->tenant->id(),
            'record_type' => $type,
            'record_id' => $record->getKey(),
            'user_id' => $user->id,
            'note' => $note !== null ? trim($note) : null,
            'due_at' => $dueAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
