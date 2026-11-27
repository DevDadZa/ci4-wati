# DevDad CI4 WATI

[![Tests](https://github.com/DevDadZa/ci4-wati/actions/workflows/tests.yml/badge.svg)](https://github.com/DevDadZa/ci4-wati/actions/workflows/tests.yml)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![CodeIgniter](https://img.shields.io/badge/CodeIgniter-4.7.4%2B-EF4223?logo=codeigniter&logoColor=white)
![License](https://img.shields.io/badge/license-proprietary-lightgrey)

**WATI messaging for CodeIgniter 4 — approved templates, session replies and webhook parsing.**

By Alwyn C. Joubert · [DevDad](https://devdad.co.za) · [LinkedIn](https://www.linkedin.com/in/acjoubert/)

A small Composer package for WATI's V3 REST API. Built for business applications
that need clear outcomes and testable messaging code. Independent project; not
affiliated with WATI, Meta or CodeIgniter.

> **Initial version:** automated checks and local HTTPS transport tests pass.
> Live WATI sends and real webhook delivery still require account-level verification.

## Features

- Discoverable `service('wati')` with CI4 environment configuration.
- Single-recipient approved-template sends, with named parameters and correlation IDs.
- Session text messages using WATI conversation identifiers.
- Recipient-result checks: an HTTP 200 is not automatically treated as acceptance.
- Bounded webhook JSON parsing and normalization of documented message/status events.
- Injectable transport, offline appointment demo and PHPUnit tests without credentials.
- HTTPS verification, timeouts, sanitized exceptions and no automatic send retries.

## Requirements and installation

PHP 8.2+, CodeIgniter 4.7.4+, Composer and cURL, plus CI4's required extensions.
The package is hosted on GitHub and is not published on Packagist. In your CI4
application, add a VCS repository to `composer.json`, retaining existing settings:

```json
{
  "repositories": [
    {"type": "vcs", "url": "https://github.com/DevDadZa/ci4-wati"}
  ]
}
```

```shell
composer require devdadza/ci4-wati:dev-main
```

Keep CI4 Composer discovery enabled. Add settings to your **application's** `.env`:

```ini
wati.apiHost = 'https://live-mt-server.wati.io'
wati.apiToken = 'your-raw-api-token'
wati.channel = ''
wati.timeout = 30
wati.connectTimeout = 10
wati.caBundle = ''
```

Use the API host assigned to your workspace/region, including a dedicated host
where applicable. V3 configuration takes the host only: no tenant ID or `/api`
suffix. `apiToken` is the raw secret without `Bearer`. `channel` is an optional
template-sending channel name/number recognized by WATI; blank uses its default.
Never take the host or token from an end-user request.

For PHP installations without a working CA configuration, `wati.caBundle` can
point to a readable trusted PEM bundle on the server. Leave it blank to use PHP's
normal trust configuration. Certificate and hostname verification remain enabled.

## Approved template message

```php
$wati = service('wati');

$result = $wati->sendTemplate(
    target: $approvedRecipient,
    template: 'appointment_reminder',
    broadcast: 'appointment-notices',
    parameters: [
        'customer_name' => 'Sam',
        'appointment_time' => '10:00',
    ],
    localMessageId: 'appointment-1001-reminder-1',
);
```

Use your approved template's exact names and string parameter values; the sample
does not create a template. The V3 request contains one recipient and its
`custom_params`. Phone numbers, contact IDs and enabled BSUIDs depend on the
workspace's supported targets. Supply a correlation ID you can store before the
send; if omitted, the package generates one and the returned result may contain it.
Correlation IDs do not make retries idempotent.

On return, the single recipient has a matching target/phone or correlation ID
and an empty `errors` array. The raw response is retained, including `broadcast_id`
when provided. A missing or unverifiable recipient outcome raises an exception.
Acceptance still does not prove delivery: process the delivery/failure webhooks.

## Session text message

```php
$result = service('wati')->sendSessionMessage(
    $conversationId,
    'Thank you. We have received your appointment enquiry.',
);
```

Use a conversation identifier obtained from WATI for the correct workspace/channel,
not an assumed contact ID. WATI must permit the active reply window. This method
sends `is_bot: true`; it does not claim a human-agent exemption. This package
does not open expired sessions or enforce the reply window locally.

## Error handling and uncertain sends

```php
try {
    $result = service('wati')->sendSessionMessage($conversationId, $reply);
} catch (\DevDad\Wati\Exception\WatiException $e) {
    $status = $e->httpStatus;
    if ($e->outcomeUnknown) {
        // Reconcile the previous attempt through WATI before any resend.
    }
} catch (\InvalidArgumentException $e) {
    // Fix invalid input or server configuration before trying again.
}
```

HTTP authentication and authorization failures are handled even if the body is
not JSON. Exceptions exclude the raw provider response, token and message body.
They expose `httpStatus` and `outcomeUnknown`. No request is retried automatically.
A false `outcomeUnknown` does not mean resending is appropriate: correct the
underlying failure, verify eligibility, and obtain the intended messaging consent.

## Webhook parsing

```php
use DevDad\Wati\Webhook\Event;

// In your authenticated receiver, after verifying its configured origin controls:
$event = Event::fromJson($this->request->getBody());
$status = $event->status();
$providerMessageId = $event->payload['whatsappMessageId'] ?? null;
$correlationId = $event->payload['localMessageId'] ?? null;
```

The parser accepts a JSON object with `eventType`, limits its size to 1 MiB by
default, validates supported identifier/text field types and preserves other
fields. Unknown event types have a `null` normalized status; they are not guessed.

| Event | Normalized status |
| --- | --- |
| `message` | `received` |
| `sessionMessageSent`, `templateMessageSent` and their `_v2` variants | `sent` |
| `sentMessageDELIVERED` and `_v2` | `delivered` |
| `sentMessageREAD` and `_v2` | `read` |
| `sentMessageREPLIED` and `_v2` | `replied` |
| `sessionMessageFailed`, `templateMessageFailed` | `failed` |

**Parsing is not authentication.** No public route is registered automatically.
Configure and verify receiver protection supported by your actual WATI subscription
and gateway before using this parser. It does not invent a signature header or
assume universal HMAC support. For `message`, `received` labels the event family;
inspect `owner` and the channel fields before treating it as an inbound customer message.

Persist/queue authorized events before acknowledging them with 2xx. Handle repeat
and out-of-order events in your application, and keep account/channel, status,
provider IDs and local correlation IDs distinct. The parser does not store,
deduplicate, order or apply events, and never sends an automatic reply.

## Offline appointment demo

Clone the package and try the demo:

```shell
git clone https://github.com/DevDadZa/ci4-wati.git
cd ci4-wati
composer install
composer demo
```

The demo prints an appointment-template request, simulates acceptance, then parses
a fictional delivery event. It **cannot send a real message** and has no live mode.
It needs no WATI account, recipient number or API token.

```text
Request accepted by fixture; delivery is not yet confirmed.
Simulated webhook: delivered | correlation: appointment-demo-1
No network request was made and no WhatsApp message was sent.
```

## Testing

```shell
composer test
composer validate --strict
composer audit
```

GitHub Actions configuration covers PHP 8.2, 8.3 and 8.4. Tests cover contract
payloads, recipient failures/omissions, invalid responses, sanitized HTTP errors,
webhooks and CI4 service discovery/configuration. Tests use fake responses.
Live WATI messaging and actual webhook delivery have not yet been verified.

### Additional verification

The full local suite passed **62 tests with 127 assertions** on PHP 8.2, 8.3 and
8.4, including four real cURL tests against a loopback HTTPS fixture. Those checks
cover JSON/header encoding, redirect rejection, request timeouts and rejection
of an untrusted certificate. A fresh CI4 app installation was checked separately.

The four transport checks require the optional fixture; without it, PHPUnit
reports them as skipped. To reproduce, generate a short-lived test certificate
with an IP SAN for `127.0.0.1` (never use a production certificate), then start:

```shell
python tests/Support/https_server.py --cert /path/to/test-cert.pem --key /path/to/test-key.pem
```

Set `WATI_TEST_HTTPS_URL` to the loopback URL printed by the server and
`WATI_TEST_CA` to the test certificate path in the test process's environment,
then run `composer test`. Stop the fixture after the run. The server binds only
to loopback and accepts only the fixed `fixture-only` token. It does not use WATI.

## Scope and deployment

This initial version implements V3 single-recipient templates and conversation
text sends. It does not include V1 adapters, bulk sends, media uploads, template
approval, webhook subscription management or a persistent delivery dashboard.
No database schema or migrations are needed.

Keep tokens in server configuration and protect application send endpoints with
authentication, authorization, input limits and appropriate rate controls. Escape
webhook/message content when rendering HTML. Configure PHP's trusted CA bundle
where needed; TLS verification stays enabled. Choose the correct token permissions
for the operation, rather than broadening access to satisfy an unrelated check.

Before production use, verify a deliberately authorized send to a test recipient,
then confirm the actual subscription's delivery and failure event flow. This
package does not implement a local message quota, consent database or durable outbox.

## References

Implementation checked against WATI documentation on 27 November 2026:

- [Template send API](https://docs.wati.io/reference/messagetemplate_sendtemplatemessages)
- [Session text API](https://docs.wati.io/reference/conversations_sendtext)
- [Authentication and regional hosts](https://docs.wati.io/reference/authentication)
- [Webhook event handling](https://docs.wati.io/reference/webhook-migration-guide)
- [Received message payload](https://docs.wati.io/reference/message-received)
- [Session failure](https://docs.wati.io/reference/session-message-failed) and [template failure](https://docs.wati.io/reference/template-message-failed)

## License

Copyright (c) 2026 Alwyn C. Joubert (DevDad). Proprietary; see [LICENSE](LICENSE).
Source visibility does not grant reuse rights. Dependencies retain their own licenses.

---

Built by [DevDad](https://devdad.co.za).

<!-- // Colossians 3:23 - Whatever you do, work at it with all your heart. -->
