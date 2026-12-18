<?php

namespace App\Services\Wa;

use RuntimeException;

class GatewayException extends RuntimeException
{
    /** @var bool */
    public $retryable;

    public function __construct($message, $retryable = true)
    {
        parent::__construct($message);
        $this->retryable = $retryable;
    }
}
