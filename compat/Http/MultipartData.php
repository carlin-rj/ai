<?php

namespace Laravel\Ai\Compat\Http;

class MultipartData
{
    /**
     * Flatten nested request parameters into Guzzle-compatible multipart elements.
     *
     * Laravel 12+ flattens nested arrays automatically inside PendingRequest::parseMultipartBodyFormat(),
     * whereas Laravel 8-11 passes raw arrays straight to Guzzle MultipartStream and throws
     * "A 'contents' key is required" when an array value lacks 'name'/'contents'.
     *
     * @param  array<string|int, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    public static function flatten(array $data, string $prefix = ''): array
    {
        $parts = [];

        foreach ($data as $key => $value) {
            if ($prefix === '' && is_int($key) && is_array($value) && array_key_exists('name', $value) && array_key_exists('contents', $value)) {
                $parts[] = $value;

                continue;
            }

            $name = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";

            if (is_array($value)) {
                if (array_key_exists('contents', $value) && array_key_exists('name', $value)) {
                    $parts[] = $value;
                } else {
                    foreach (static::flatten($value, $name) as $nestedPart) {
                        $parts[] = $nestedPart;
                    }
                }

                continue;
            }

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            $parts[] = [
                'name' => $name,
                'contents' => $value,
            ];
        }

        return $parts;
    }
}
