<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati\Transport;

interface TransportInterface
{
    /** @return array{status: int, body: string} */
    public function send(string $url, string $token, array $payload): array;
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
