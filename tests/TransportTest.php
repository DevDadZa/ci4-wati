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

use DevDad\Wati\Exception\WatiException;
use DevDad\Wati\Transport\CurlTransport;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
    private function fixture(): array
    {
        $url = getenv('WATI_TEST_HTTPS_URL');
        $ca = getenv('WATI_TEST_CA');
        if (! $url || ! $ca) {
            self::markTestSkipped('Optional local HTTPS fixture not configured.');
        }
        if (! preg_match('~^https://127\.0\.0\.1:\d+$~D', $url)) {
            self::fail('Transport tests must use the local fixture only.');
        }
        return [$url, $ca];
    }

    public function testRealHttpsRequestEncodingAndHeaders(): void
    {
        [$url, $ca] = $this->fixture();
        $result = (new CurlTransport(5, 2, $ca))->send($url . '/echo', 'fixture-only', ['text' => "Hello & café\nSecond line"]);
        $body = json_decode($result['body'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(200, $result['status']);
        self::assertSame('Bearer fixture-only', $body['authorization']);
        self::assertSame('application/json', $body['content_type']);
        self::assertSame(['text' => "Hello & café\nSecond line"], $body['payload']);
    }

    public function testRedirectIsNotFollowed(): void
    {
        [$url, $ca] = $this->fixture();
        self::assertSame(302, (new CurlTransport(5, 2, $ca))->send($url . '/redirect', 'fixture-only', [])['status']);
    }

    public function testTimeoutIsAnUnknownOutcome(): void
    {
        [$url, $ca] = $this->fixture();
        try {
            (new CurlTransport(1, 1, $ca))->send($url . '/slow', 'fixture-only', []);
            self::fail('Expected timeout.');
        } catch (WatiException $e) {
            self::assertTrue($e->outcomeUnknown);
        }
    }

    public function testUntrustedCertificateIsRejected(): void
    {
        [$url] = $this->fixture();
        $this->expectException(WatiException::class);
        (new CurlTransport(5, 2))->send($url . '/echo', 'fixture-only', []);
    }

    public function testMissingCaBundleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CurlTransport(5, 2, __DIR__ . '/does-not-exist.pem');
    }

    public function testInvalidTimeoutIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CurlTransport(0);
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
