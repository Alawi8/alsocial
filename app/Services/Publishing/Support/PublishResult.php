<?php

namespace App\Services\Publishing\Support;

/**
 * Immutable result of a single publish attempt.
 */
final class PublishResult
{
    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    private function __construct(
        public readonly bool $ok,
        public readonly ?string $externalId = null,
        public readonly ?string $url = null,
        public readonly ?int $httpStatus = null,
        public readonly array $request = [],
        public readonly array $response = [],
        public readonly ?string $error = null,
        public readonly int $durationMs = 0,
        public readonly bool $simulated = false,
    ) {}

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    public static function success(
        string $externalId,
        array $request = [],
        array $response = [],
        ?string $url = null,
        ?int $httpStatus = 200,
        int $durationMs = 0,
        bool $simulated = false,
    ): self {
        return new self(
            ok: true,
            externalId: $externalId,
            url: $url,
            httpStatus: $httpStatus,
            request: $request,
            response: $response,
            durationMs: $durationMs,
            simulated: $simulated,
        );
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    public static function failure(
        string $error,
        array $request = [],
        array $response = [],
        ?int $httpStatus = null,
        int $durationMs = 0,
        bool $simulated = false,
    ): self {
        return new self(
            ok: false,
            httpStatus: $httpStatus,
            request: $request,
            response: $response,
            error: $error,
            durationMs: $durationMs,
            simulated: $simulated,
        );
    }
}
