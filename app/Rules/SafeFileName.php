<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SafeFileName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $isValidFileName = is_string($value)
            && $value !== ''
            && strpbrk($value, '/\\') === false
            && preg_match('/[\x00-\x1F]/', $value) !== 1;

        if (! $isValidFileName) {
            $fail('The :attribute must be a valid file name.');
        }
    }
}
