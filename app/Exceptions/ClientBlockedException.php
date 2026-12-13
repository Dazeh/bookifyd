<?php

namespace App\Exceptions;

use RuntimeException;

/** The shop has stopped this client booking online. They're told to get in touch instead. */
class ClientBlockedException extends RuntimeException
{
    public function __construct(string $message = 'Online booking isn\'t available for you here. Please contact the shop to book.')
    {
        parent::__construct($message);
    }
}
