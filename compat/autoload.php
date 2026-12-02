<?php

spl_autoload_register(function (string $class): void {
    static $resolvingJsonSchema = false;
    static $usingCompatJsonSchema = false;

    $baseDir = __DIR__.'/Illuminate';

    if (str_starts_with($class, 'Illuminate\\Contracts\\JsonSchema\\')) {
        $relative = substr($class, strlen('Illuminate\\Contracts\\JsonSchema\\'));
        $file = $baseDir.'/Contracts/JsonSchema/'.str_replace('\\', '/', $relative).'.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }

    if (str_starts_with($class, 'Illuminate\\JsonSchema\\')) {
        if ($class !== 'Illuminate\\JsonSchema\\JsonSchema' && ! $usingCompatJsonSchema) {
            if ($resolvingJsonSchema) {
                return;
            }

            $resolvingJsonSchema = true;

            try {
                class_exists('Illuminate\\JsonSchema\\JsonSchema');
            } finally {
                $resolvingJsonSchema = false;
            }

            if (! $usingCompatJsonSchema) {
                return;
            }
        }

        $relative = substr($class, strlen('Illuminate\\JsonSchema\\'));
        $file = $baseDir.'/JsonSchema/'.str_replace('\\', '/', $relative).'.php';

        if (is_file($file)) {
            if ($class === 'Illuminate\\JsonSchema\\JsonSchema') {
                $usingCompatJsonSchema = true;
            }

            require $file;
        }

        return;
    }

    if ($class === 'Illuminate\\Support\\Traits\\InteractsWithData') {
        $file = $baseDir.'/Support/Traits/InteractsWithData.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }

    if ($class === 'Illuminate\\Support\\Sleep') {
        $file = $baseDir.'/Support/Sleep.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }

    if ($class === 'Illuminate\\Foundation\\Queue\\Queueable') {
        if (! trait_exists('Illuminate\\Foundation\\Queue\\Queueable', false)
            && trait_exists('Illuminate\\Bus\\Queueable')) {
            class_alias('Illuminate\\Bus\\Queueable', 'Illuminate\\Foundation\\Queue\\Queueable');
        }
    }
}, true, false);

if (! function_exists('array_any')) {
    /**
     * Polyfill for PHP 8.4's array_any().
     *
     * @param  array<mixed>  $array
     */
    function array_any(array $array, callable $callback): bool
    {
        foreach ($array as $key => $value) {
            if ($callback($value, $key)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('array_all')) {
    /**
     * Polyfill for PHP 8.4's array_all().
     *
     * @param  array<mixed>  $array
     */
    function array_all(array $array, callable $callback): bool
    {
        foreach ($array as $key => $value) {
            if (! $callback($value, $key)) {
                return false;
            }
        }

        return true;
    }
}

if (! function_exists('json_validate')) {
    /**
     * Polyfill for PHP 8.3's json_validate().
     */
    function json_validate(string $json, int $depth = 512, int $flags = 0): bool
    {
        if ($json === '') {
            return false;
        }

        json_decode($json, null, $depth, $flags);

        return json_last_error() === JSON_ERROR_NONE;
    }
}

require_once __DIR__.'/Illuminate/Support/helpers.php';
