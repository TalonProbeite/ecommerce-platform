<?php

return [
    // This service authenticates via JWT and has no local users, session guards,
    // password reset brokers, or local API tokens.
    'defaults' => [
        'guard' => null,
        'passwords' => null,
    ],

    'guards' => [],
    'providers' => [],
    'passwords' => [],
];
