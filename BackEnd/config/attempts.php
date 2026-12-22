<?php

return [
    'submit_grace_seconds' => (int) env('ATTEMPT_SUBMIT_GRACE_SECONDS', 5),
    'pass_percentage' => (float) env('ATTEMPT_PASS_PERCENTAGE', 50),
];
