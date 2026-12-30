<?php

// Staff work runs in the caller. Exceptions propagate and JobFailed is logged.
return [
    'default' => 'sync',
    'connections' => [
        'sync' => ['driver' => 'sync'],
    ],
    'failed' => ['driver' => 'null'],
];
