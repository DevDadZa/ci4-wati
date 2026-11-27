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
use DevDad\Wati\Config\Services;
use DevDad\Wati\Config\Wati;
use PHPUnit\Framework\TestCase;

final class IntegrationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require dirname(__DIR__) . '/vendor/codeigniter4/framework/system/Test/bootstrap.php';
    }

    public function testCi4DiscoversAndSharesService(): void
    {
        self::assertInstanceOf(Client::class, service('wati'));
        self::assertSame(service('wati'), service('wati'));
        self::assertNotSame(service('wati'), Services::wati(false));
    }

    public function testEnvironmentConfiguration(): void
    {
        $previous = getenv('wati.channel');
        putenv('wati.channel=demo-channel');
        try {
            self::assertSame('demo-channel', (new Wati())->channel);
        } finally {
            putenv($previous === false ? 'wati.channel' : 'wati.channel=' . $previous);
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
