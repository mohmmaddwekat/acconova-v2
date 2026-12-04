<?php

namespace App\Console\Commands;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Services\Finance\LedgerPostingService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:backfill-ledger {--organization= : Organization id (defaults to every organization)} {--apply : Write the entries (default is a dry run that only counts them)}')]
#[Description('Post existing invoices, payments, adjustments and opening balances to the general ledger')]
class BackfillLedger extends Command
{
    public function handle(LedgerPostingService $ledger, TenantContext $tenant): int
    {
        $organizations = Organization::query()
            ->when($this->option('organization'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        if ($organizations->isEmpty()) {
            $this->error('No organization found.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');

        foreach ($organizations as $organization) {
            $tenant->set($organization, OrganizationRole::Owner);
            $counts = ['post' => 0, 'reverse' => 0, 'repost' => 0, 'failed' => 0];

            foreach (LedgerPostingService::sources() as $class) {
                $class::query()->orderBy('id')->each(function ($source) use ($ledger, $apply, &$counts): void {
                    try {
                        $action = $apply ? $ledger->sync($source) : $ledger->plan($source);
                    } catch (\Throwable $exception) {
                        $counts['failed']++;
                        $this->warn(class_basename($source).' #'.$source->getKey().': '.$exception->getMessage());

                        return;
                    }

                    if ($action !== null) {
                        $counts[$action]++;
                    }
                });
            }

            $this->info(sprintf(
                '%s #%d: %d to post, %d to reverse, %d to repost, %d failed%s.',
                $organization->name,
                $organization->id,
                $counts['post'],
                $counts['reverse'],
                $counts['repost'],
                $counts['failed'],
                $apply ? '' : ' (dry run, nothing written; pass --apply to post)',
            ));

            $tenant->clear();
        }

        return self::SUCCESS;
    }
}
