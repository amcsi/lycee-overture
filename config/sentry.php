<?php
declare(strict_types=1);

use amcsi\LyceeOverture\Debug\SentryEventTrimmer;

// Merged over the defaults in vendor/sentry/sentry-laravel/config/sentry.php.
return [
    // An array callable rather than a closure, so that `config:cache` still works.
    'before_send' => [SentryEventTrimmer::class, 'beforeSend'],
];
