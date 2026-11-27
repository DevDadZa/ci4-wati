<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati;

use DevDad\Wati\Exception\WatiException;
use DevDad\Wati\Transport\TransportInterface;

final class Client
{
    private string $host;

    public function __construct(private TransportInterface $transport, string $apiHost,
        private string $apiToken, private string $channel = '')
    {
        $parts = parse_url($apiHost);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment']) || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new \InvalidArgumentException('Use an HTTPS API host only, without credentials, tenant ID, port or API path.');
        }
        $this->host = rtrim($apiHost, '/');
    }

    /** $parameters is a map of approved WATI parameter names to string values. */
    public function sendTemplate(string $target, string $template, string $broadcast,
        array $parameters = [], ?string $localMessageId = null): array
    {
        foreach ([$target, $template, $broadcast] as $value) {
            $this->requireText($value);
        }
        $params = [];
        foreach ($parameters as $name => $value) {
            if (! is_string($name) || trim($name) === '' || ! is_string($value)) {
                throw new \InvalidArgumentException('Template parameters must map names to string values.');
            }
            $params[] = ['name' => $name, 'value' => $value];
        }
        // Always supply correlation so a returned phone number can be matched even for a contact-ID target.
        $localMessageId ??= bin2hex(random_bytes(16));
        $this->requireText($localMessageId);
        $recipient = ['target' => $target, 'local_message_id' => $localMessageId];
        if ($params !== []) {
            $recipient['custom_params'] = $params;
        }
        $payload = ['template_name' => $template, 'broadcast_name' => $broadcast, 'recipients' => [$recipient]];
        if ($this->channel !== '') {
            $payload['channel'] = $this->channel;
        }
        $result = $this->request('/api/ext/v3/messageTemplates/send', $payload);
        if (($result['success'] ?? null) !== true) {
            throw new WatiException('WATI did not accept the template request. Inspect the account/template configuration.', 200,
                ($result['success'] ?? null) !== false);
        }
        if (! empty($result['error'])) {
            throw new WatiException('WATI reported a template business error. Reconcile before retrying.', 200, true);
        }
        $recipients = $result['recipients'] ?? null;
        if (! is_array($recipients) || count($recipients) !== 1 || ! is_array($recipients[0] ?? null)) {
            throw new WatiException('WATI returned an unresolved recipient outcome. Reconcile before retrying.', 200, true);
        }
        $returned = $recipients[0];
        if (isset($returned['local_message_id']) && $returned['local_message_id'] !== ''
            && $returned['local_message_id'] !== $localMessageId) {
            throw new WatiException('WATI returned a conflicting correlation ID. Reconcile before retrying.', 200, true);
        }
        $matches = ($returned['local_message_id'] ?? null) === $localMessageId
            || ($returned['target'] ?? null) === $target || ($returned['phone_number'] ?? null) === $target;
        if (! $matches || ! array_key_exists('errors', $returned) || ! is_array($returned['errors'])) {
            throw new WatiException('WATI recipient outcome could not be verified. Reconcile before retrying.', 200, true);
        }
        if ($returned['errors'] !== []) {
            throw new WatiException('WATI rejected the template recipient. Check recipient eligibility and template parameters.', 200);
        }
        return $result;
    }

    /** Use a conversation identifier returned by WATI, not an assumed contact ID. */
    public function sendSessionMessage(string $conversationId, string $text): array
    {
        $this->requireText($conversationId);
        $this->requireText($text);
        $result = $this->request('/api/ext/v3/conversations/messages/text',
            ['target' => $conversationId, 'text' => $text, 'is_bot' => true]);
        if (! is_array($result['message'] ?? null) || ! is_string($result['message']['id'] ?? null)
            || trim($result['message']['id']) === '') {
            throw new WatiException('WATI returned an unverified session-message outcome. Reconcile before retrying.', 200, true);
        }
        $messageStatus = $result['message']['status'] ?? null;
        if ($messageStatus !== null && ! is_string($messageStatus)) {
            throw new WatiException('WATI returned an invalid message status. Reconcile before retrying.', 200, true);
        }
        if (strtolower($messageStatus ?? '') === 'failed') {
            throw new WatiException('WATI reported a failed session message.', 200);
        }
        return $result;
    }

    private function request(string $path, array $payload): array
    {
        if (trim($this->apiToken) === '' || preg_match('/\s/', $this->apiToken)) {
            throw new \InvalidArgumentException('Configure the raw WATI API token without a Bearer prefix or whitespace.');
        }
        try {
            json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Message fields must contain valid UTF-8.');
        }
        $response = $this->transport->send($this->host . $path, $this->apiToken, $payload);
        $status = $response['status'];
        if ($status < 200 || $status >= 300) {
            $message = match ($status) {
                401 => 'WATI authentication failed.',
                403 => 'WATI access denied. Check scope, role and workspace permissions.',
                429 => 'WATI rate or usage limit exceeded.',
                default => 'WATI rejected the request or is unavailable.',
            };
            throw new WatiException($message, $status, $status >= 500 || $status < 100);
        }
        try {
            $result = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new WatiException('WATI returned invalid JSON. Reconcile before retrying.', $status, true);
        }
        if (! is_array($result) || ! str_starts_with(ltrim($response['body']), '{')) {
            throw new WatiException('WATI returned an unexpected response. Reconcile before retrying.', $status, true);
        }
        return $result;
    }

    private function requireText(string $value): void
    {
        if (trim($value) === '' || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new \InvalidArgumentException('A non-empty value without unsupported control characters is required.');
        }
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
