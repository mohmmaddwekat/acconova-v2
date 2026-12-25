<?php

namespace App\Services\Billing;

use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Runs a billing action and turns a failure into the JSON error the app expects,
 * so a provider outage never shows the customer a server error.
 */
class BillingActionResponder
{
    /**
     * @param  callable(): array<string, mixed>  $work  returns the success response body
     * @param  string  $code  error code sent for an unexpected failure
     * @param  string  $fallbackMessage  message sent when the failure has none
     * @param  bool  $showMessage  send the failure's own message when it has one
     * @param  bool  $refusals  report a BillingFlowException with its own message and code
     */
    public function respond(callable $work, string $code, string $fallbackMessage, bool $showMessage = true, bool $refusals = true, int $status = 422): JsonResponse
    {
        try {
            return response()->json($work());
        } catch (BillingFlowException $exception) {
            if ($refusals) {
                return response()->json(['message' => $exception->getMessage(), 'code' => $exception->errorCode], 422);
            }

            return $this->failure($exception, $code, $fallbackMessage, $showMessage, $status);
        } catch (Throwable $exception) {
            return $this->failure($exception, $code, $fallbackMessage, $showMessage, $status);
        }
    }

    private function failure(Throwable $exception, string $code, string $fallbackMessage, bool $showMessage, int $status): JsonResponse
    {
        report($exception);

        return response()->json([
            'message' => $showMessage && $exception->getMessage() !== '' ? $exception->getMessage() : $fallbackMessage,
            'code' => $code,
        ], $status);
    }
}
