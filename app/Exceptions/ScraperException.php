<?php

namespace App\Exceptions;

class ScraperException extends \RuntimeException
{
    public function __construct(string $message, public array $diagnostics = [])
    {
        parent::__construct($message);
    }
}
