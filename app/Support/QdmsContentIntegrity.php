<?php

namespace App\Support;

/**
 * Stable document hash independent of JSON object-key ordering.
 * List order is significant (document block order must never be reordered).
 */
final class QdmsContentIntegrity
{
    public static function hash(array $content): string
    {
        return hash('sha256', json_encode(
            self::canonicalize($content),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        ));
    }

    public static function matches(array $content, ?string $storedHash): bool
    {
        if (!is_string($storedHash) || !preg_match('/\A[0-9a-f]{64}\z/iD', $storedHash)) {
            return false;
        }

        // New records: independent of JSON object-key ordering.
        if (hash_equals(strtolower($storedHash), self::hash($content))) {
            return true;
        }

        // Backward compatibility for V1.5 records where the original
        // noncanonical encoding happens to be preserved by the database.
        $legacy = hash('sha256', json_encode(
            $content,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
        return hash_equals(strtolower($storedHash), $legacy);
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map([self::class, 'canonicalize'], $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }
        return $value;
    }
}
