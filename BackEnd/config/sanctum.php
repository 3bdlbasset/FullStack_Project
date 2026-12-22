<?php

return [
    // This API uses bearer personal access tokens, not browser session cookies.
    'guard' => [],
    'expiration' => (int) env('SANCTUM_EXPIRATION', 1440),
];
