<?php

return [
    // Independent base64-encoded random secrets. Never reuse APP_KEY.
    'active_version' => env('RESULT_LOOKUP_ACTIVE_VERSION', 'v1'),
    'keys' => json_decode(env('RESULT_LOOKUP_KEYS', '{}'), true),
];
