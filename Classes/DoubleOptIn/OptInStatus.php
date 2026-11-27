<?php

declare(strict_types=1);

namespace BrainAppeal\FormPlus\DoubleOptIn;

/**
 * Result of a confirmation link for the form that is currently processed.
 */
enum OptInStatus: string
{
    /** valid link of a submission that is not confirmed yet: the form values are restored */
    case Confirmable = 'confirmable';
    case AlreadyConfirmed = 'alreadyConfirmed';
    case Expired = 'expired';
    case Invalid = 'invalid';
}
