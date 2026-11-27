<?php

declare(strict_types=1);

namespace BrainAppeal\FormPlus\DoubleOptIn;

/**
 * A confirmation link that was opened for a form (see DoubleOptInConfirmationListener).
 */
final readonly class OptInConfirmation
{
    public function __construct(
        public OptInStatus $status,
        public int $uid = 0,
    ) {}
}
