<?php

namespace Laravel\Ai\Compat\Http;

use Symfony\Component\HttpFoundation\StreamedResponse;

class StreamResponder
{
    /**
     * Create a streamed HTTP response compatible with Laravel 8-13.
     *
     * @param  callable(): iterable<string>  $generatorFactory
     * @param  array<string, string>  $headers
     */
    public static function stream(callable $generatorFactory, array $headers = []): StreamedResponse
    {
        return response()->stream(function () use ($generatorFactory): void {
            foreach ($generatorFactory() as $chunk) {
                echo $chunk;

                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            }
        }, 200, $headers);
    }
}
