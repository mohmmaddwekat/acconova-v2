<?php

namespace App\Actions\Governance;

use Illuminate\Support\Facades\DB;

class DeleteNotificationRule
{
    public function execute(object $rule): void
    {
        DB::table('notification_rules')->where('id', $rule->id)->delete();
    }
}
