<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\DoubleOptIn;

/**
 * A confirmation link that was opened for a form (see DoubleOptInConfirmationListener).
 */
final readonly class OptInConfirmation
{
    public function __construct(
        public OptInStatus $status,
        public int $uid = 0,
        /** true if the user pressed the confirm button (POST), false if only the link was opened */
        public bool $explicit = false,
    ) {}
}
