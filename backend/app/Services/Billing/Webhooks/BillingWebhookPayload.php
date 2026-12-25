<?php

namespace App\Services\Billing\Webhooks;

use Carbon\CarbonImmutable;

/**
 * Reads and normalizes values from billing provider webhook payloads.
 */
class BillingWebhookPayload
{
    public function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return $this->stringOrNull($value);
    }

    public function stringOrNull(
        mixed $value,
    ): ?string {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function positiveInt(
        mixed $value,
    ): ?int {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }

    public function timestamp(
        mixed $value,
    ): ?CarbonImmutable {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        if ($value <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC(
            $value,
        );
    }
}
