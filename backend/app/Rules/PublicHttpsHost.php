<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Blocks endpoints that could reach the server's own network: localhost, .local names and IP literals.
 */
class PublicHttpsHost implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || filter_var($host, FILTER_VALIDATE_IP)) {
            $fail('Use a public HTTPS hostname. Localhost and IP-literal endpoints are blocked.');
        }
    }
}
