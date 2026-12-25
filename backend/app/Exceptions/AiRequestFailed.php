<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * An AI request that must be answered with a specific JSON error instead of a
 * generic failure (service unavailable, credits exhausted, nothing to analyze).
 */
class AiRequestFailed extends Exception
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $errorCode = null,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('The AI service is not configured.', 503, 'AI_UNAVAILABLE');
    }

    public static function unavailable(): self
    {
        return new self('The AI service is temporarily unavailable.', 502, 'AI_UNAVAILABLE');
    }

    public static function creditsRequired(string $message): self
    {
        return new self($message, 402, 'AI_CREDITS_REQUIRED', ['billing_url' => '/app/billing']);
    }

    /**
     * These are expected, user-facing outcomes answered with a JSON error, so
     * they are not written to the error log.
     */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            ...($this->errorCode === null ? [] : ['code' => $this->errorCode]),
            ...$this->extra,
        ], $this->status);
    }
}
