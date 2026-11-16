<?php

namespace App\Services\Madani;

use RuntimeException;

class MadaniException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message, $status);
    }
}
