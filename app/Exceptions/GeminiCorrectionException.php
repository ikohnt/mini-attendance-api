<?php

namespace App\Exceptions;

use RuntimeException;

class GeminiCorrectionException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
    ) {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('Gemini API key is not configured.', 503);
    }

    public static function timeout(): self
    {
        return new self('Gemini API request timed out. Please try again.', 504);
    }

    public static function connectionFailed(): self
    {
        return new self('Could not connect to Gemini API. Please try again.', 502);
    }

    public static function requestFailed(int $upstreamStatus): self
    {
        return new self("Gemini API request failed (HTTP {$upstreamStatus}).", 502);
    }

    public static function invalidResponse(): self
    {
        return new self('Gemini API returned an invalid JSON response.', 502);
    }
}
