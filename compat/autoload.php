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

    if ($class === 'Illuminate\\Broadcasting\\AnonymousEvent') {
        $file = $baseDir.'/Broadcasting/AnonymousEvent.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }

    if ($class === 'Illuminate\\Foundation\\Queue\\Queueable') {
        $file = $baseDir.'/Foundation/Queue/Queueable.php';

        if (is_file($file)) {
            require $file;
        }

        return;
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

if (! function_exists('once')) {
    /**
     * Polyfill for Laravel 11's once() helper on Laravel 8-10.
     *
     * @template TReturnType
     *
     * @param  callable(): TReturnType  $callback
     * @return TReturnType
     */
    function once(callable $callback)
    {
        static $values = null;
        static $globalScope = null;

        $values ??= new WeakMap();
        $globalScope ??= new stdClass();

        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 2);
        $file = $trace[0]['file'] ?? '';

        if (str_contains($file, "eval()'d code")) {
            return $callback();
        }

        $normalize = static function (mixed $value) use (&$normalize): mixed {
            if (is_object($value)) {
                return ['__obj__' => spl_object_id($value)];
            }

            if (is_array($value)) {
                return array_map($normalize, $value);
            }

            return $value;
        };

        $uses = $callback instanceof Closure
            ? array_map($normalize, (new ReflectionFunction($callback))->getStaticVariables())
            : [];

        $hash = md5(sprintf(
            '%s@%s%s:%s (%s)',
            $file,
            isset($trace[1]['class']) ? ($trace[1]['class'].'@') : '',
            $trace[1]['function'] ?? '{main}',
            $trace[0]['line'] ?? 0,
            serialize($uses),
        ));

        $object = $trace[1]['object'] ?? $globalScope;

        $bucket = $values[$object] ?? [];

        if (array_key_exists($hash, $bucket)) {
            return $bucket[$hash];
        }

        $result = $callback();
        $bucket[$hash] = $result;
        $values[$object] = $bucket;

        return $result;
    }
}

require_once __DIR__.'/Illuminate/Support/helpers.php';
