<?php

namespace App\Exceptions;

/**
 * An invoice was asked for and it is not certain that none was made: no answer in time, an answer cut
 * off, or something that failed after it. An invoice is payable the moment it exists, so what it is for
 * must not be given up. The cause is getPrevious().
 */
class InvoiceMayExistException extends \Exception
{
    public function __construct(\Throwable $cause)
    {
        parent::__construct($cause->getMessage(), 0, $cause);
    }
}
