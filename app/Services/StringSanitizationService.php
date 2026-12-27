<?php

namespace App\Services;

class StringSanitizationService
{
    /**
     * Sanitize string input by removing HTML tags and trimming whitespace
     *
     * @param  string|null  $value  The input string to sanitize
     * @return string The sanitized string, or empty string if input is null/empty
     */
    public function sanitize(?string $value): string
    {
        if (! $value) {
            return '';
        }

        return trim(strip_tags($value));
    }

    /**
     * Alias for sanitize() method for backward compatibility
     *
     * @param  string|null  $value  The input string to sanitize
     * @return string The sanitized string, or empty string if input is null/empty
     */
    public function sanitizeString(?string $value): string
    {
        return $this->sanitize($value);
    }

    /**
     * Sanitize multiple strings at once
     *
     * @param  array<string, string|null>  $values  Array of key-value pairs to sanitize
     * @return array<string, string> Array with sanitized values
     */
    public function sanitizeArray(array $values): array
    {
        return array_map(fn ($value) => $this->sanitize($value), $values);
    }
}
