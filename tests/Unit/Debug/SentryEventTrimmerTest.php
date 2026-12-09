<?php
declare(strict_types=1);

namespace Tests\Unit\Debug;

use amcsi\LyceeOverture\Debug\SentryEventTrimmer;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;

class SentryEventTrimmerTest extends TestCase
{
    public function testTruncatesLongExceptionValues(): void
    {
        $event = Event::createEvent();
        $event->setExceptions([
            new ExceptionDataBag(new \Exception(str_repeat('a', 10000))),
            new ExceptionDataBag(new \Exception('short')),
        ]);

        SentryEventTrimmer::beforeSend($event);

        [$long, $short] = $event->getExceptions();
        self::assertSame(
            str_repeat('a', SentryEventTrimmer::MAX_EXCEPTION_VALUE_LENGTH) . '… [truncated 1808 characters]',
            $long->getValue()
        );
        self::assertSame('short', $short->getValue());
    }

    public function testTruncatesLongMessage(): void
    {
        $event = Event::createEvent();
        $event->setMessage(str_repeat('a', 9000));

        SentryEventTrimmer::beforeSend($event);

        self::assertSame(
            str_repeat('a', SentryEventTrimmer::MAX_MESSAGE_LENGTH) . '… [truncated 808 characters]',
            $event->getMessage()
        );
    }

    public function testTruncatesLongBreadcrumbMessages(): void
    {
        $event = Event::createEvent();
        $event->setBreadcrumb([
            new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'db.sql.query', str_repeat('a', 2000)),
            new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'db.sql.query', 'select 1'),
            new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'navigation'),
        ]);

        SentryEventTrimmer::beforeSend($event);

        [$long, $short, $noMessage] = $event->getBreadcrumbs();
        self::assertSame(
            str_repeat('a', SentryEventTrimmer::MAX_BREADCRUMB_MESSAGE_LENGTH) . '… [truncated 976 characters]',
            $long->getMessage()
        );
        self::assertSame('select 1', $short->getMessage());
        self::assertNull($noMessage->getMessage());
    }

    public function testTruncatesLongBreadcrumbMetadata(): void
    {
        $event = Event::createEvent();
        $event->setBreadcrumb([
            new Breadcrumb(Breadcrumb::LEVEL_WARNING, Breadcrumb::TYPE_DEFAULT, 'log', 'Failed', [
                'trace' => str_repeat('a', 2000),
                'context' => ['exception' => str_repeat('b', 2000)],
                'small' => ['ok' => true],
                'count' => 3,
            ]),
        ]);

        SentryEventTrimmer::beforeSend($event);

        $metadata = $event->getBreadcrumbs()[0]->getMetadata();
        self::assertSame(
            str_repeat('a', SentryEventTrimmer::MAX_BREADCRUMB_MESSAGE_LENGTH) . '… [truncated 976 characters]',
            $metadata['trace']
        );
        self::assertIsString($metadata['context']);
        self::assertStringStartsWith('{"exception":"bbb', $metadata['context']);
        self::assertStringEndsWith('… [truncated 992 characters]', $metadata['context']);
        self::assertSame(['ok' => true], $metadata['small']);
        self::assertSame(3, $metadata['count']);
    }
}
