<?php

namespace App\Domains\Agreements\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A drawn signature as the page sends it: a PNG data URL, small, and really a
 * PNG. It is printed into a page and a PDF, so nothing else is accepted.
 */
class SignatureImage implements ValidationRule
{
    private const MAX_BYTES = 400_000;

    private const MAX_SIDE = 2000;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $value, $match) !== 1) {
            $fail('signature_invalid');

            return;
        }

        $png = base64_decode($match[1], true);

        if ($png === false || strlen($png) > self::MAX_BYTES || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            $fail('signature_invalid');

            return;
        }

        $size = @getimagesizefromstring($png);

        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE) {
            $fail('signature_invalid');
        }
    }
}
