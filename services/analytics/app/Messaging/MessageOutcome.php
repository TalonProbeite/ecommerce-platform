<?php

declare(strict_types=1);

namespace App\Messaging;

enum MessageOutcome: string
{
    case Ack = 'ack';

    case Reject = 'reject';

    case Retry = 'retry';
}
