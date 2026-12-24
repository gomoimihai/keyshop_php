<?php

declare(strict_types=1);

namespace App\Application\Exception;

/**
 * A final answer from the bank. Trying again cannot change it.
 */
final class CardDeclined extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The card was declined.');
    }
}
