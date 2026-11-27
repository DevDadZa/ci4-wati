<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati\Tests;

use DevDad\Wati\Webhook\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EventTest extends TestCase
{
    public static function events(): array
    {
        return [['message', 'received'], ['sessionMessageSent', 'sent'], ['templateMessageSent_v2', 'sent'],
            ['sentMessageDELIVERED', 'delivered'], ['sentMessageDELIVERED_v2', 'delivered'],
            ['sentMessageREAD_v2', 'read'], ['sentMessageREPLIED', 'replied'],
            ['templateMessageFailed', 'failed'], ['sessionMessageFailed', 'failed'], ['futureEvent', null]];
    }

    #[DataProvider('events')]
    public function testEventNormalization(string $type, ?string $status): void
    {
        $event = Event::fromJson(json_encode(['eventType' => $type, 'id' => 'demo', 'extra' => true]));
        self::assertSame($status, $event->status());
        self::assertTrue($event->payload['extra']);
        self::assertSame($type, $event->type);
    }

    public static function invalid(): array
    {
        return [['bad'], ['[]'], ['null'], ['{}'], ['{"eventType":3}'],
            ['{"eventType":" "}'], ['{"eventType":"message","id":[]}']];
    }

    #[DataProvider('invalid')]
    public function testMalformedWebhooksAreRejected(string $body): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Event::fromJson($body);
    }

    public function testOversizedPayloadIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Event::fromJson('{"eventType":"message"}', 5);
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
