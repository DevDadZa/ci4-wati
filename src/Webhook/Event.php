<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

namespace DevDad\Wati\Webhook;

/** Parsing does not authenticate a webhook or establish that its contents are trustworthy. */
final class Event
{
    private function __construct(public readonly string $type, public readonly array $payload) {}

    public static function fromJson(string $body, int $maxBytes = 1048576): self
    {
        if ($maxBytes < 1 || strlen($body) > $maxBytes) {
            throw new \InvalidArgumentException('Webhook payload exceeds the configured size limit.');
        }
        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Webhook payload is not valid JSON.');
        }
        if (! is_array($data) || ! str_starts_with(ltrim($body), '{')
            || ! is_string($data['eventType'] ?? null) || trim($data['eventType']) === '') {
            throw new \InvalidArgumentException('Expected a webhook object with a non-empty eventType.');
        }
        foreach (['id', 'whatsappMessageId', 'localMessageId', 'channelPhoneNumber', 'waId', 'text'] as $field) {
            if (isset($data[$field]) && ! is_string($data[$field])) {
                throw new \InvalidArgumentException('Unexpected webhook field type.');
            }
        }
        return new self($data['eventType'], $data);
    }

    /** Unknown events stay unknown; raw data is retained for application-specific handling. */
    public function status(): ?string
    {
        return match ($this->type) {
            'message' => 'received',
            'sessionMessageSent', 'sessionMessageSent_v2', 'templateMessageSent', 'templateMessageSent_v2' => 'sent',
            'sentMessageDELIVERED', 'sentMessageDELIVERED_v2' => 'delivered',
            'sentMessageREAD', 'sentMessageREAD_v2' => 'read',
            'sentMessageREPLIED', 'sentMessageREPLIED_v2' => 'replied',
            'sessionMessageFailed', 'templateMessageFailed' => 'failed',
            default => null,
        };
    }
}

// Colossians 3:23 - Whatever you do, work at it with all your heart.
