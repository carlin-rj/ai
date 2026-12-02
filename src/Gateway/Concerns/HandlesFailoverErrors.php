<?php

namespace Laravel\Ai\Gateway\Concerns;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

trait HandlesFailoverErrors
{
    /**
     * Execute a callback with failoverable error handling.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function withErrorHandling(string $providerName, Closure $callback): mixed
    {
        try {
            $lastException = null;

            return retry(
                2,
                function () use ($callback, &$lastException) {
                    try {
                        $result = $callback();

                        if ($result instanceof Response && $result->failed()) {
                            $result->throw();
                        }

                        return $result;
                    } catch (Throwable $e) {
                        $lastException = $e;

                        throw $e;
                    }
                },
                function (int $attempt, ?Throwable $exception = null) use (&$lastException): int {
                    $exception ??= $lastException;

                    return $exception !== null ? ($this->retryAfterSeconds($exception) ?? 0) * 1000 : 0;
                },
                fn (Throwable $exception): bool => $this->retryAfterSeconds($exception) !== null,
            );
        } catch (ConnectionException $connectionException) {
            throw ProviderConnectionException::forProvider(
                $providerName, $connectionException->getCode(), $connectionException
            );
        } catch (RequestException $requestException) {
            if ($requestException->response !== null) {
                $status = $requestException->response->status();

                if ($this->isInvalidApiKey($requestException)) {
                    throw new InvalidApiKeyException(
                        $providerName,
                        $requestException->response,
                        property_exists($requestException, 'truncateExceptionsAt') ? $requestException->truncateExceptionsAt : null,
                    );
                }

                if ($this->isInsufficientCredits($requestException)) {
                    throw InsufficientCreditsException::forProvider(
                        $providerName, $requestException->getCode(), $requestException
                    );
                }

                if ($status === 429) {
                    throw RateLimitedException::forProvider(
                        $providerName, $requestException->getCode(), $requestException
                    );
                }

                if (in_array($status, $this->overloadedStatusCodes())) {
                    throw ProviderOverloadedException::forProvider(
                        $providerName, $requestException->getCode(), $requestException
                    );
                }

                $message = $requestException->response->json('error.message');

                if (is_string($message) && $patterns = $this->insufficientCreditPatterns()) {
                    $message = strtolower($message);

                    foreach ($patterns as $pattern) {
                        if (str_contains($message, (string) $pattern)) {
                            throw InsufficientCreditsException::forProvider(
                                $providerName, $requestException->getCode(), $requestException
                            );
                        }
                    }
                }
            }

            throw $requestException;
        }
    }

    /**
     * Get the short Retry-After delay of a rate limited or overloaded response, if it has one.
     */
    protected function retryAfterSeconds(Throwable $exception): ?int
    {
        if (! $exception instanceof RequestException || $exception->response === null) {
            return null;
        }

        if ($this->isInsufficientCredits($exception)) {
            return null;
        }

        $status = $exception->response->status();

        if ($status !== 429 && ! in_array($status, $this->overloadedStatusCodes())) {
            return null;
        }

        $retryAfter = $exception->response->header('Retry-After');

        return ctype_digit($retryAfter) && (int) $retryAfter <= 10 ? (int) $retryAfter : null;
    }

    /**
     * Determine if the provider rejected the request for a missing or invalid API key.
     */
    protected function isInvalidApiKey(RequestException $exception): bool
    {
        return $exception->response?->status() === 401;
    }

    /**
     * Determine if the response is a 402, or a 429 insufficient credits or quota error rather than a rate limit.
     */
    protected function isInsufficientCredits(RequestException $exception): bool
    {
        $status = $exception->response?->status();

        if ($status === 402) {
            return true;
        }

        if ($status !== 429) {
            return false;
        }

        $codes = $this->insufficientCreditCodes();

        return in_array($exception->response->json('error.code'), $codes, true)
            || in_array($exception->response->json('error.type'), $codes, true);
    }

    /**
     * The status codes that indicate a provider is transiently unavailable and the request should fail over.
     *
     * @return list<int>
     */
    protected function overloadedStatusCodes(): array
    {
        return [502, 503, 504, 520, 522, 524];
    }

    /**
     * The patterns used to detect insufficient credits or quota errors.
     *
     * @return list<string>
     */
    protected function insufficientCreditPatterns(): array
    {
        return [];
    }

    /**
     * The error codes or types that indicate insufficient credits or quota on a 429 response.
     *
     * @return list<string>
     */
    protected function insufficientCreditCodes(): array
    {
        // OpenAI sends these with a 429 status, and may still use "insufficient_quota" as the error type.
        return [
            'insufficient_quota',
            'credit_balance_exhausted',
            'organization_spend_limit_exceeded',
            'project_spend_limit_exceeded',
            'organization_usage_limit_exceeded',
        ];
    }
}
