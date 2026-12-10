<?php

namespace App\Services\Billing;

use RuntimeException;

/** A billing refusal the customer can safely be told about; the code selects the translated message. */
final class BillingFlowException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
