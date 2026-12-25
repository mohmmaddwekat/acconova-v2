<?php

namespace App\Actions\Collaboration;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CompleteRecordReminder
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Complete one of the user's own reminders on the record.
     */
    public function execute(User $user, string $type, Model $record, int $reminderId): void
    {
        DB::table('record_reminders')
            ->where('organization_id', $this->tenant->id())
            ->where('record_type', $type)
            ->where('record_id', $record->getKey())
            ->where('id', $reminderId)
            ->where('user_id', $user->id)
            ->update(['completed_at' => now(), 'updated_at' => now()]);
    }
}
