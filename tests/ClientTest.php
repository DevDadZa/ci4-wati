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

use DevDad\Wati\Client;
use DevDad\Wati\Exception\WatiException;
use DevDad\Wati\Transport\TransportInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private function fake(array|string $body, int $status = 200): TransportInterface
    {
        return new class($body, $status) implements TransportInterface {
            public array $payload = [];
            public string $url = '';
            public int $calls = 0;
            public function __construct(private array|string $body, private int $status) {}
            public function send(string $url, string $token, array $payload): array
            {
                $this->calls++;
                $this->url = $url;
                $this->payload = $payload;
                return ['status' => $this->status, 'body' => is_string($this->body) ? $this->body : json_encode($this->body, JSON_THROW_ON_ERROR)];
            }
        };
    }

    private function client(TransportInterface $transport, string $token = 'test-only', string $channel = ''): Client
    {
        return new Client($transport, 'https://live-mt-server.wati.io/', $token, $channel);
    }

    public function testTemplateUsesV3ContractAndCorrelatesRecipient(): void
    {
        $transport = $this->fake(['success' => true, 'broadcast_id' => 'demo',
            'recipients' => [['local_message_id' => 'appointment-1', 'phone_number' => '15555550100', 'errors' => []]]]);
        $result = $this->client($transport, channel: '15555550199')->sendTemplate('contact-demo', 'appointment', 'demo',
            ['customer_name' => 'Sam'], 'appointment-1');
        self::assertSame('demo', $result['broadcast_id']);
        self::assertSame('https://live-mt-server.wati.io/api/ext/v3/messageTemplates/send', $transport->url);
        self::assertSame('15555550199', $transport->payload['channel']);
        self::assertSame([['name' => 'customer_name', 'value' => 'Sam']], $transport->payload['recipients'][0]['custom_params']);
        self::assertArrayNotHasKey('parameters', $transport->payload);
    }

    public function testParameterlessTemplateAndGeneratedCorrelation(): void
    {
        $transport = $this->fake(['success' => true, 'recipients' => [['target' => 'demo', 'errors' => []]]]);
        $this->client($transport)->sendTemplate('demo', 'welcome', 'example');
        self::assertArrayNotHasKey('custom_params', $transport->payload['recipients'][0]);
        self::assertArrayNotHasKey('channel', $transport->payload);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $transport->payload['recipients'][0]['local_message_id']);
    }

    public function testSessionMessageUsesConversationTarget(): void
    {
        $transport = $this->fake(['message' => ['id' => 'message-demo', 'status' => 'sent']]);
        $this->client($transport)->sendSessionMessage('conversation-demo', 'Hello');
        self::assertSame('https://live-mt-server.wati.io/api/ext/v3/conversations/messages/text', $transport->url);
        self::assertSame(['target' => 'conversation-demo', 'text' => 'Hello', 'is_bot' => true], $transport->payload);
    }

    public static function templateFailures(): array
    {
        return [
            [['success' => false, 'error' => 'private provider detail'], false],
            [['success' => true, 'recipients' => []], true],
            [['success' => true, 'recipients' => [['target' => 'other', 'errors' => []]]], true],
            [['success' => true, 'recipients' => [['target' => 'demo', 'errors' => ['private detail']]]], false],
            [['success' => true, 'recipients' => [['target' => 'demo']]], true],
            [['success' => 'true'], true],
        ];
    }

    #[DataProvider('templateFailures')]
    public function testHttp200DoesNotMeanRecipientAcceptance(array $response, bool $unknown): void
    {
        $transport = $this->fake($response);
        try {
            $this->client($transport)->sendTemplate('demo', 'welcome', 'example');
            self::fail('Expected failure.');
        } catch (WatiException $e) {
            self::assertSame($unknown, $e->outcomeUnknown);
            self::assertStringNotContainsString('private', $e->getMessage());
            self::assertSame(1, $transport->calls);
        }
    }

    public static function httpErrors(): array
    {
        return [[401, false], [403, false], [429, false], [500, true], [503, true]];
    }

    #[DataProvider('httpErrors')]
    public function testErrorsDoNotRequireJsonAndAreNotRetried(int $status, bool $unknown): void
    {
        $transport = $this->fake('private server page', $status);
        try {
            $this->client($transport)->sendSessionMessage('conversation-demo', 'Hello');
            self::fail('Expected HTTP failure.');
        } catch (WatiException $e) {
            self::assertSame($status, $e->httpStatus);
            self::assertSame($unknown, $e->outcomeUnknown);
            self::assertStringNotContainsString('private', $e->getMessage());
            self::assertSame(1, $transport->calls);
        }
    }

    public static function malformed(): array
    {
        return [['not JSON'], ['[]'], ['null'], ['{"message":null}'], ['{"message":{"id":""}}'],
            ['{"message":{"id":"demo","status":[]}}']];
    }

    #[DataProvider('malformed')]
    public function testInvalidSessionOutcomeIsUnknown(string $body): void
    {
        try {
            $this->client($this->fake($body))->sendSessionMessage('conversation-demo', 'Hello');
            self::fail('Expected unknown outcome.');
        } catch (WatiException $e) {
            self::assertTrue($e->outcomeUnknown);
        }
    }

    public static function invalidHosts(): array
    {
        return [['http://example.com'], ['https://example.com/1234'], ['https://example.com/api'],
            ['https://user@example.com'], ['https://example.com?secret=x'], ['https://example.com#x'], ['https://example.com:8443']];
    }

    #[DataProvider('invalidHosts')]
    public function testInvalidHostsAreRejected(string $host): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client($this->fake([]), $host, 'test');
    }

    public static function invalidTokens(): array
    {
        return [[''], ['Bearer token'], ["token\r\nInjected: header"]];
    }

    #[DataProvider('invalidTokens')]
    public function testInvalidTokenDoesNotMakeARequest(string $token): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::never())->method('send');
        $this->expectException(\InvalidArgumentException::class);
        $this->client($transport, $token)->sendSessionMessage('conversation-demo', 'Hello');
    }

    public function testInvalidTemplateParametersDoNotMakeARequest(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::never())->method('send');
        $this->expectException(\InvalidArgumentException::class);
        $this->client($transport)->sendTemplate('demo', 'welcome', 'example', ['count' => 3]);
    }

    public function testBlankMessageDoesNotMakeARequest(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::never())->method('send');
        $this->expectException(\InvalidArgumentException::class);
        $this->client($transport)->sendSessionMessage('conversation-demo', ' ');
    }

    public function testFailedSessionMessageIsNotAccepted(): void
    {
        $this->expectException(WatiException::class);
        $this->client($this->fake(['message' => ['id' => 'demo', 'status' => 'failed']]))
            ->sendSessionMessage('conversation-demo', 'Hello');
    }

    public function testTopLevelBusinessErrorIsRejected(): void
    {
        $this->expectException(WatiException::class);
        $this->client($this->fake(['success' => true, 'error' => 'failure']))
            ->sendTemplate('demo', 'welcome', 'example');
    }

    public function testConflictingCorrelationIsNotAcceptedEvenWithMatchingPhone(): void
    {
        $this->expectException(WatiException::class);
        $this->client($this->fake(['success' => true, 'recipients' => [
            ['phone_number' => 'demo', 'local_message_id' => 'another-send', 'errors' => []],
        ]]))->sendTemplate('demo', 'welcome', 'example', [], 'this-send');
    }

    public function testInvalidUtf8DoesNotReachTransport(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::never())->method('send');
        $this->expectException(\InvalidArgumentException::class);
        $this->client($transport)->sendSessionMessage('demo', "\xFF");
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
