<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:backfill-ledger')]
#[Description('Command description')]
class BackfillLedger extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        //
    }
}
