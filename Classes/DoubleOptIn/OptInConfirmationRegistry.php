<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\DoubleOptIn;

use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Remembers for the current request which form was opened with a confirmation link
 * (set by DoubleOptInConfirmationListener, read by DoubleOptInFinisher).
 */
final class OptInConfirmationRegistry
{
    /**
     * @var \WeakMap<FormRuntime, OptInConfirmation>
     */
    private \WeakMap $confirmations;

    public function __construct()
    {
        $this->confirmations = new \WeakMap();
    }

    public function set(FormRuntime $formRuntime, OptInConfirmation $confirmation): void
    {
        $this->confirmations[$formRuntime] = $confirmation;
    }

    public function get(FormRuntime $formRuntime): ?OptInConfirmation
    {
        return $this->confirmations[$formRuntime] ?? null;
    }
}
