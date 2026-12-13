<?php

namespace App\Services\Platform;

use App\Models\PlatformAuditLog;
use Throwable;

/**
 * Append-only record of sensitive actions taken in the platform admin.
 */
final class PlatformAudit
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function record(string $action, ?string $subject = null, array $meta = []): void
    {
        try {
            PlatformAuditLog::query()->create([
                'user_id' => auth()->id(),
                'action' => $action,
                'subject' => $subject,
                'meta' => $meta === [] ? null : $meta,
                'ip' => request()->ip(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
