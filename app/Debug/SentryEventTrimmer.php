<?php
declare(strict_types=1);

namespace amcsi\LyceeOverture\Debug;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;

/**
 * Shortens oversized strings in Sentry events so Sentry doesn't reject them as too large.
 *
 * Query exceptions from bulk inserts carry the whole SQL with all values inlined, and the
 * SQL query breadcrumbs of those inserts are long too.
 */
class SentryEventTrimmer
{
    public const MAX_EXCEPTION_VALUE_LENGTH = 8192;
    public const MAX_MESSAGE_LENGTH = 8192;
    public const MAX_BREADCRUMB_MESSAGE_LENGTH = 1024;

    public static function beforeSend(Event $event, ?EventHint $hint = null): Event
    {
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::truncate($exception->getValue(), self::MAX_EXCEPTION_VALUE_LENGTH));
        }

        $message = $event->getMessage();
        if ($message !== null && mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            $event->setMessage(self::truncate($message, self::MAX_MESSAGE_LENGTH));
        }

        $event->setBreadcrumb(array_map(
            function (Breadcrumb $breadcrumb) {
                $message = $breadcrumb->getMessage();
                if ($message !== null) {
                    $breadcrumb = $breadcrumb->withMessage(
                        self::truncate($message, self::MAX_BREADCRUMB_MESSAGE_LENGTH)
                    );
                }
                // Log breadcrumbs can carry whole exceptions in their data.
                foreach ($breadcrumb->getMetadata() as $name => $value) {
                    if (!is_string($value)) {
                        $value = json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE) ?: '';
                        if (mb_strlen($value) <= self::MAX_BREADCRUMB_MESSAGE_LENGTH) {
                            continue;
                        }
                    }
                    $breadcrumb = $breadcrumb->withMetadata(
                        $name,
                        self::truncate($value, self::MAX_BREADCRUMB_MESSAGE_LENGTH)
                    );
                }
                return $breadcrumb;
            },
            $event->getBreadcrumbs()
        ));

        return $event;
    }

    private static function truncate(string $value, int $maxLength): string
    {
        if (mb_strlen($value) <= $maxLength) {
            return $value;
        }
        $suffix = sprintf('… [truncated %d characters]', mb_strlen($value) - $maxLength);
        return mb_substr($value, 0, $maxLength) . $suffix;
    }
}
