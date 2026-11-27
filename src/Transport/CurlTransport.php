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

use DevDad\Wati\Exception\WatiException;

final class CurlTransport implements TransportInterface
{
    public function __construct(private int $timeout = 30, private int $connectTimeout = 10,
        private string $caBundle = '')
    {
        if ($timeout < 1 || $connectTimeout < 1) {
            throw new \InvalidArgumentException('Timeouts must be positive.');
        }
        if ($caBundle !== '' && (! is_file($caBundle) || ! is_readable($caBundle))) {
            throw new \InvalidArgumentException('The configured CA bundle must be a readable file.');
        }
    }

    public function send(string $url, string $token, array $payload): array
    {
        if (preg_match('/\s/', $token) || $token === '') {
            throw new \InvalidArgumentException('Use a non-empty raw API token without whitespace.');
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $handle = curl_init($url);
        if ($handle === false) {
            throw new WatiException('Could not initialize HTTP transport.');
        }
        try {
            curl_setopt_array($handle, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT => $this->timeout, CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_POSTFIELDS => $body, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if ($this->caBundle !== '') {
                curl_setopt($handle, CURLOPT_CAINFO, $this->caBundle);
            }
            $response = curl_exec($handle);
            if ($response === false) {
                throw new WatiException('WATI connection failed or timed out. Reconcile the send before retrying.', 0, true);
            }
            return ['status' => (int) curl_getinfo($handle, CURLINFO_HTTP_CODE), 'body' => $response];
        } finally {
            curl_close($handle);
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
