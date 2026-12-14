<?php
declare(strict_types=1);

namespace Cvms\Auth;

use RuntimeException;

/**
 * HTTP-status-carrying authentication/authorization exception.
 */
final class AuthException extends RuntimeException
{
    public function __construct(string $message, private int $httpCode = 403)
    {
        parent::__construct($message, $httpCode);
    }

    public function httpCode(): int
    {
        return $this->httpCode;
    }
}
