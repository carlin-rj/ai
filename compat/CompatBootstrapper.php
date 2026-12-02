<?php

namespace Laravel\Ai\Compat;

use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use Laravel\Ai\Compat\Database\VectorMacros;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Uid\Ulid;

class CompatBootstrapper
{
    protected static bool $booted = false;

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
            Str::macro('uuid7', static function (?DateTimeInterface $time = null): UuidInterface {
                static $lastMs = -1;
                static $sequence = 0;

                $ms = $time instanceof DateTimeInterface
                    ? ((int) $time->format('U') * 1000) + (int) $time->format('v')
                    : (int) (microtime(true) * 1000);

                if ($time === null) {
                    if ($ms <= $lastMs) {
                        $ms = $lastMs;
                        $sequence = ($sequence + 1) & 0x0FFF;

                        if ($sequence === 0) {
                            $ms++;
                        }
                    } else {
                        $sequence = random_int(0, 0x03FF);
                    }

                    $lastMs = $ms;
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
            });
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
    }
}
