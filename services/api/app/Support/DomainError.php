<?php

namespace App\Support;

/** A business-rule failure that should be shown to the client with a stable error code. */
class DomainError extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
