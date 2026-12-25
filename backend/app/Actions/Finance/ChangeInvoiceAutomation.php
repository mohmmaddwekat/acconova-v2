<?php

namespace App\Actions\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Small changes to saved templates and recurring profiles.
 */
class ChangeInvoiceAutomation
{
    public function deleteTemplate(object $template): void
    {
        DB::table('invoice_templates')->where('id', $template->id)->delete();
    }

    public function setRecurringActive(object $profile, bool $active): void
    {
        DB::table('recurring_invoice_profiles')->where('id', $profile->id)->update([
            'active' => $active,
            'updated_at' => now(),
        ]);
    }

    public function deleteRecurring(object $profile): void
    {
        DB::table('recurring_invoice_profiles')->where('id', $profile->id)->delete();
    }
}
