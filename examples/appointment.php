<?php
/**
 * @package     DevDad CI4 WATI
 * @author      Alwyn C. Joubert (DevDad)
 * @title       WATI Integration for CodeIgniter 4
 * @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
 * @license     Proprietary License
 */
declare(strict_types=1);

use DevDad\Wati\Client;
use DevDad\Wati\Transport\TransportInterface;
use DevDad\Wati\Webhook\Event;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// This demo has no live mode: it cannot accidentally send a WhatsApp message.
$transport = new class implements TransportInterface {
    public function send(string $url, string $token, array $payload): array
    {
        echo "Template request (offline fixture):\n" . json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        return ['status' => 200, 'body' => json_encode(['success' => true, 'broadcast_id' => 'demo-broadcast',
            'recipients' => [['target' => 'demo-contact', 'local_message_id' => 'appointment-demo-1', 'errors' => []]]], JSON_THROW_ON_ERROR)];
    }
};
$wati = new Client($transport, 'https://live-mt-server.wati.io', 'offline-only');
$wati->sendTemplate('demo-contact', 'appointment_reminder', 'appointment-demo',
    ['customer_name' => 'Sam', 'appointment_time' => '10:00'], 'appointment-demo-1');
echo "Request accepted by fixture; delivery is not yet confirmed.\n";
$event = Event::fromJson('{"eventType":"sentMessageDELIVERED_v2","id":"demo-message","localMessageId":"appointment-demo-1"}');
echo 'Simulated webhook: ' . $event->status() . ' | correlation: ' . $event->payload['localMessageId'] . "\n";
echo "No network request was made and no WhatsApp message was sent.\n";

// Colossians 3:23 - Whatever you do, work at it with all your heart.
