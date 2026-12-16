<?php

declare(strict_types=1);

namespace App\Messaging;

final class InboundRules
{
    public const array EVENT_ID = ['required', 'uuid'];

    public const array SCHEMA_VERSION = ['required', 'integer', 'in:1'];

    public const array TIMESTAMP = ['required', 'date_format:Y-m-d\TH:i:s.uP,Y-m-d\TH:i:sP'];

    public const array UUID = ['required', 'uuid'];

    private function __construct()
    {
    }
}
