<?php

namespace Laravel\Ai\Compat;

use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use JsonSerializable;
use Laravel\Ai\Compat\Database\VectorMacros;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Uid\Ulid;
use Traversable;
use UnitEnum;
use WeakMap;

class CompatBootstrapper
{
    protected static bool $booted = false;

    protected static int $uuid7LastMs = -1;

    protected static int $uuid7Sequence = 0;

    /**
     * Register Laravel 8-11 compatibility macros and adapters.
     */
    public static function boot(): void
    {
        if (static::$booted) {
            return;
        }

        static::$booted = true;

        static::registerStrMacros();
        static::registerArrMacros();
        static::registerHttpMacros();

        VectorMacros::register();
    }

    /**
     * Register missing Str macros on Laravel 8-10.
     */
    protected static function registerStrMacros(): void
    {
        if (! method_exists(Str::class, 'uuid7') && ! Str::hasMacro('uuid7')) {
            Str::macro('uuid7', static fn (?DateTimeInterface $time = null): UuidInterface => CompatBootstrapper::generateUuid7($time));
        }

        if (! method_exists(Str::class, 'ulid') && ! Str::hasMacro('ulid')) {
            Str::macro('ulid', static function (?DateTimeInterface $time = null): Ulid {
                return $time instanceof DateTimeInterface
                    ? new Ulid(Ulid::generate($time))
                    : new Ulid;
            });
        }

        if (! method_exists(Str::class, 'chopStart') && ! Str::hasMacro('chopStart')) {
            Str::macro('chopStart', static function (string $subject, string|array $needle): string {
                foreach ((array) $needle as $item) {
                    if ($item !== '' && str_starts_with($subject, (string) $item)) {
                        return substr($subject, strlen((string) $item));
                    }
                }

                return $subject;
            });
        }

        if (! method_exists(Str::class, 'chopEnd') && ! Str::hasMacro('chopEnd')) {
            Str::macro('chopEnd', static function (string $subject, string|array $needle): string {
                foreach ((array) $needle as $item) {
                    if ($item !== '' && str_ends_with($subject, (string) $item)) {
                        return substr($subject, 0, -strlen((string) $item));
                    }
                }

                return $subject;
            });
        }

        if (! method_exists(Str::class, 'squish') && ! Str::hasMacro('squish')) {
            Str::macro('squish', static function (string $value): string {
                $trimmed = preg_replace('~^[\s\x{FEFF}]+|[\s\x{FEFF}]+$~u', '', $value) ?? trim($value);

                return preg_replace('~(\s|\x{3164}|\x{1160})+~u', ' ', $trimmed) ?? $trimmed;
            });
        }

        if (! method_exists(Stringable::class, 'value') && ! Stringable::hasMacro('value')) {
            Stringable::macro('value', function (): string {
                /** @var Stringable $this */
                return (string) $this;
            });
        }

        if (! method_exists(Stringable::class, 'toString') && ! Stringable::hasMacro('toString')) {
            Stringable::macro('toString', function (): string {
                /** @var Stringable $this */
                return (string) $this;
            });
        }
    }

    /**
     * Register missing Arr macros on Laravel 8.
     */
    protected static function registerArrMacros(): void
    {
        if (! method_exists(Arr::class, 'join') && ! Arr::hasMacro('join')) {
            Arr::macro('join', static function (array $array, string $glue, string $finalGlue = ''): string {
                if ($finalGlue === '') {
                    return implode($glue, $array);
                }

                if ($array === []) {
                    return '';
                }

                if (count($array) === 1) {
                    return (string) end($array);
                }

                $finalItem = array_pop($array);

                return implode($glue, $array).$finalGlue.$finalItem;
            });
        }

        if (! method_exists(Arr::class, 'map') && ! Arr::hasMacro('map')) {
            Arr::macro('map', static function (array $array, callable $callback): array {
                $keys = array_keys($array);

                try {
                    $items = array_map($callback, $array, $keys);
                } catch (\ArgumentCountError) {
                    $items = array_map($callback, $array);
                }

                return array_combine($keys, $items);
            });
        }

        if (! method_exists(Arr::class, 'mapWithKeys') && ! Arr::hasMacro('mapWithKeys')) {
            Arr::macro('mapWithKeys', static function (array $array, callable $callback): array {
                $result = [];

                foreach ($array as $key => $value) {
                    foreach ($callback($value, $key) as $mapKey => $mapValue) {
                        $result[$mapKey] = $mapValue;
                    }
                }

                return $result;
            });
        }

        if (! method_exists(Arr::class, 'some') && ! Arr::hasMacro('some')) {
            Arr::macro('some', static function (array $array, callable $callback): bool {
                foreach ($array as $key => $value) {
                    if ($callback($value, $key)) {
                        return true;
                    }
                }

                return false;
            });
        }

        if (! method_exists(Arr::class, 'every') && ! Arr::hasMacro('every')) {
            Arr::macro('every', static function (array $array, callable $callback): bool {
                foreach ($array as $key => $value) {
                    if (! $callback($value, $key)) {
                        return false;
                    }
                }

                return true;
            });
        }

        if (! method_exists(Arr::class, 'from') && ! Arr::hasMacro('from')) {
            Arr::macro('from', static function (mixed $items): array {
                return match (true) {
                    is_array($items) => $items,
                    $items instanceof Enumerable => $items->all(),
                    $items instanceof Arrayable => $items->toArray(),
                    $items instanceof Traversable => iterator_to_array($items),
                    $items instanceof Jsonable => json_decode($items->toJson(), true),
                    $items instanceof JsonSerializable => (array) $items->jsonSerialize(),
                    $items instanceof UnitEnum => [$items],
                    $items instanceof WeakMap => iterator_to_array($items),
                    default => (array) $items,
                };
            });
        }
    }

    /**
     * Register missing PendingRequest macros on Laravel 8-9.
     */
    protected static function registerHttpMacros(): void
    {
        if (! method_exists(PendingRequest::class, 'throw') && ! PendingRequest::hasMacro('throw')) {
            PendingRequest::macro('throw', function (?callable $callback = null): PendingRequest {
                /** @var PendingRequest $this */
                return $this->withMiddleware(function (callable $handler) use ($callback): callable {
                    return function ($request, array $options) use ($handler, $callback) {
                        return $handler($request, $options)->then(function (ResponseInterface $psrResponse) use ($callback): ResponseInterface {
                            $response = new Response($psrResponse);

                            if ($response->failed()) {
                                $response->throw($callback);
                            }

                            return $psrResponse;
                        });
                    };
                });
            });
        }

        if (! method_exists(PendingRequest::class, 'withQueryParameters') && ! PendingRequest::hasMacro('withQueryParameters')) {
            PendingRequest::macro('withQueryParameters', function (array $parameters): PendingRequest {
                /** @var PendingRequest $this */
                return $this->withOptions(['query' => $parameters]);
            });
        }

        if (! method_exists(PendingRequest::class, 'maxRedirects') && ! PendingRequest::hasMacro('maxRedirects')) {
            PendingRequest::macro('maxRedirects', function (int $max): PendingRequest {
                /** @var PendingRequest $this */
                return $this->withOptions(['allow_redirects' => ['max' => $max]]);
            });
        }

        if (! method_exists(PendingRequest::class, 'connectTimeout') && ! PendingRequest::hasMacro('connectTimeout')) {
            PendingRequest::macro('connectTimeout', function (int $seconds): PendingRequest {
                /** @var PendingRequest $this */
                return $this->withOptions(['connect_timeout' => $seconds]);
            });
        }
    }

    /**
     * Generate a strictly monotonic UUIDv7 with class-scoped monotonic state.
     */
    public static function generateUuid7(?DateTimeInterface $time = null): UuidInterface
    {
        $ms = $time instanceof DateTimeInterface
            ? ((int) $time->format('U') * 1000) + (int) $time->format('v')
            : (int) (microtime(true) * 1000);

        if ($time === null) {
            if ($ms <= static::$uuid7LastMs) {
                $ms = static::$uuid7LastMs;
                static::$uuid7Sequence = (static::$uuid7Sequence + 1) & 0x0FFF;

                if (static::$uuid7Sequence === 0) {
                    $ms++;
                }
            } else {
                static::$uuid7Sequence = random_int(0, 0x03FF);
            }

            static::$uuid7LastMs = $ms;
            $sequence = static::$uuid7Sequence;
        } else {
            $sequence = random_int(0, 0x0FFF);
        }

        $timestampBytes = substr(pack('J', $ms), 2, 6);
        $randA = pack('n', 0x7000 | $sequence);
        $randB = random_bytes(8);
        $randB[0] = chr((ord($randB[0]) & 0x3F) | 0x80);

        $hex = bin2hex($timestampBytes.$randA.$randB);

        return Uuid::fromString(sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        ));
    }
}
