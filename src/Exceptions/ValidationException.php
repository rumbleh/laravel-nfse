<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Exceptions;

class ValidationException extends NfseException
{
    /** @param string[] $errors */
    public function __construct(
        string $message,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }
}
