<?php

use App\Enums\OrganizationRole;
use App\Models\BackupJob;
use App\Models\Organization;
use App\Models\User;
use App\Services\Backup\WorkspaceBackupService;
use App\Services\Billing\BillingGrowthLifecycleService;
use App\Services\Billing\BillingGrowthService;
use App\Services\Billing\StripeSubscriptionManager;
use App\Services\Finance\CurrencyRateRefresher;
use App\Services\Finance\FinanceArchiveService;
use App\Services\Finance\InvoiceAutomationService;
use App\Services\Notifications\ContractReminders;
use App\Services\Notifications\NotificationCenter;
use App\Services\Production\ProductCostRefresher;
use App\Services\Reports\ScheduledReportService;
use App\Services\Staff\StaffMonthlyEntitlementService;
use App\Services\Staff\StaffScheduledTermsService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('user:make-platform-admin {email} {--super}', function (): int {
    $email = strtolower(trim((string) $this->argument('email')));
    $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

    if (! $user) {
        $this->error("No user exists with email {$email}.");

        return 1;
    }

    $role = $this->option('super')
        ? User::PLATFORM_ROLE_SUPER_ADMIN
        : User::PLATFORM_ROLE_ADMIN;

    $user->forceFill(['platform_role' => $role])->save();

    $this->info("{$user->email} is now a {$role}.");

    return 0;
})->purpose('Grant a user AccoNova platform administration access');

Artisan::command('user:remove-platform-admin {email}', function (): int {
    $email = strtolower(trim((string) $this->argument('email')));
    $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

    if (! $user) {
        $this->error("No user exists with email {$email}.");

        return 1;
    }

    $user->forceFill(['platform_role' => User::PLATFORM_ROLE_USER])->save();

    $this->info("Platform administration access removed from {$user->email}.");

    return 0;
})->purpose('Remove AccoNova platform administration access from a user');

Artisan::command('notifications:sync', function (): void {
    Organization::query()->chunkById(100, function ($organizations): void {
        foreach ($organizations as $organization) {
            app(NotificationCenter::class)->syncDue($organization->id);
            app(ContractReminders::class)->syncOrganization($organization->id);
        }
    });
})->purpose('Persist upcoming and overdue payment and opted-in procurement contract notifications');

Schedule::command('notifications:sync')->hourly()->withoutOverlapping();

Artisan::command('production:refresh-costs', function (TenantContext $tenant): void {
    Organization::query()->chunkById(100, function ($organizations) use ($tenant): void {
        foreach ($organizations as $organization) {
            $tenant->set($organization, OrganizationRole::Owner);
            $result = app(ProductCostRefresher::class)->refresh();

            if ($result['changed'] || $result['materials'] > 0) {
                $this->info("Organization {$organization->id}: {$result['materials']} material costs, {$result['products']} product costs updated.");
            }
        }
    });
})->purpose('Keep raw material and product costs current from purchases, production, wages and expenses');

Schedule::command('production:refresh-costs')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('reports:sync-scheduled', function (): void {
    Organization::query()->chunkById(100, function ($organizations): void {
        foreach ($organizations as $organization) {
            app(ScheduledReportService::class)->runDue($organization->id);
        }
    });
})->purpose('Generate due scheduled report snapshots and notify recipients');

Schedule::command('reports:sync-scheduled')->hourly()->withoutOverlapping();

Artisan::command('invoices:sync-recurring', function (): void {
    $tenant = app(TenantContext::class);

    Organization::query()->chunkById(100, function ($organizations) use ($tenant): void {
        foreach ($organizations as $organization) {
            try {
                $tenant->set($organization, OrganizationRole::Owner);
                app(InvoiceAutomationService::class)->syncDue($organization->id);
            } finally {
                $tenant->clear();
            }
        }
    });
})->purpose('Create review-only drafts for due recurring invoice profiles');

Schedule::command('invoices:sync-recurring')->hourly()->withoutOverlapping();

Artisan::command('staff:sync-entitlements', function (): void {
    $tenant = app(TenantContext::class);

    Organization::query()->chunkById(100, function ($organizations) use ($tenant): void {
        foreach ($organizations as $organization) {
            $ownerId = $organization->users()
                ->wherePivot('role', OrganizationRole::Owner->value)
                ->value('users.id');

            if (! $ownerId) {
                continue;
            }

            try {
                $tenant->set($organization, OrganizationRole::Owner);
                app(StaffScheduledTermsService::class)->apply();
                app(StaffMonthlyEntitlementService::class)->syncOrganization((int) $ownerId);
            } finally {
                $tenant->clear();
            }
        }
    });
})->purpose('Accrue attendance-backed salary so every employee balance is current');

Schedule::command('staff:sync-entitlements')->hourly()->withoutOverlapping();

Artisan::command('billing:growth-sync', function (): void {
    Organization::query()->chunkById(100, function ($organizations): void {
        foreach ($organizations as $organization) {
            app(BillingGrowthLifecycleService::class)->process($organization);
            app(BillingGrowthService::class)->syncOrganization($organization);
        }
    });
})->purpose('Refresh AccoNova billing health, grace, retention and recovery signals');

Schedule::command('billing:growth-sync')->hourly()->withoutOverlapping();

Artisan::command('billing:sync-addons', function (): void {
    $rows = [];

    foreach (app(StripeSubscriptionManager::class)->syncAddonCatalog() as $addon) {
        foreach ((array) ($addon['prices'] ?? []) as $interval => $price) {
            $rows[] = [
                (string) ($addon['key'] ?? '—'),
                (string) $interval,
                (string) ($price['price_id'] ?? '—'),
                (bool) ($price['created'] ?? false) ? 'created' : 'existing',
            ];
        }
    }

    $this->table(['Add-on', 'Interval', 'Stripe Price', 'Status'], $rows);
    $this->info('AccoNova Stripe add-on catalog is ready.');
})->purpose('Create or reuse recurring Stripe products and prices for capacity add-ons');

Artisan::command('finance:purge-archive', function (): void {
    $tenant = app(TenantContext::class);

    Organization::query()->chunkById(100, function ($organizations) use ($tenant): void {
        foreach ($organizations as $organization) {
            if (! ($organization->preferences[FinanceArchiveService::AUTO_PURGE_PREFERENCE] ?? false)) {
                continue;
            }

            $ownerId = $organization->users()
                ->wherePivot('role', OrganizationRole::Owner->value)
                ->value('users.id');

            try {
                $tenant->set($organization, OrganizationRole::Owner);
                $deleted = app(FinanceArchiveService::class)->purgeOlderThan(now()->subMonth(), (int) $ownerId);
                $this->info("{$organization->name}: {$deleted['documents']} invoices, {$deleted['movements']} cash movements, {$deleted['adjustments']} difference entries deleted.");
            } finally {
                $tenant->clear();
            }
        }
    });
})->purpose('Delete finance archive records older than a month for workspaces that turned on automatic clean-up');

Schedule::command('finance:purge-archive')->monthly()->withoutOverlapping();

Artisan::command('currency:refresh-rates', function (): void {
    $refresher = app(CurrencyRateRefresher::class);

    Organization::query()->each(fn (Organization $organization) => $refresher->refreshIfDue($organization));
})->purpose('Refresh the saved currency rates of every workspace from the internet (skips those that opted out or were refreshed in the last 6 hours)');

Schedule::command('currency:refresh-rates')->everySixHours()->withoutOverlapping();

Artisan::command('billing:revenue-report', function (): void {
    $metrics = app(BillingGrowthService::class)->platformMetrics();
    $this->table(['Metric', 'Value'], collect($metrics)->map(
        fn ($value, $key): array => [(string) $key, (string) $value],
    )->values()->all());
})->purpose('Show internal AccoNova subscription revenue and recovery metrics');

Artisan::command('backups:run-due', function (): void {
    $service = app(WorkspaceBackupService::class);

    BackupJob::query()->where('run_type', 'scheduler')->where('next_run_at', '<=', now())->each(function (BackupJob $job) use ($service): void {
        $job->forceFill(['next_run_at' => $service->nextRun($job)])->save();
        $service->execute($service->start($job, null, 'scheduler'));
    });
})->purpose('Run the workspace backup jobs that are due');

Schedule::command('backups:run-due')->everyMinute()->withoutOverlapping();
