<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Extra safety checks for URLs that will be published to the public API and
 * rendered as links by the frontend. Used together with Laravel's own
 * `url:http,https` rule, not instead of it.
 *
 *  - http/https only (blocks javascript:, data:, file:, etc.)
 *  - a host must be present
 *  - no embedded credentials (https://user:password@host) — contact fields
 *    are public and must never carry secrets
 *  - no whitespace or control characters
 */
class PublicContactUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a valid link.');

            return;
        }

        if (preg_match('/[\x00-\x20\x7F]/', $value)) {
            $fail('The :attribute must not contain spaces or control characters.');

            return;
        }

        $parts = parse_url($value);

        if ($parts === false
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host'])) {
            $fail('The :attribute must be a valid http or https link (for example https://example.com/page).');

            return;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('The :attribute must not contain a username or password.');
        }
    }
}
