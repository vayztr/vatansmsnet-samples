<?php
// 15 - Webhook alıcısı: VatanSMS'ten gelen olayları kendi sunucunuzda alın
//   POST /webhooks/channel : WhatsApp Business, Web Chat ve Instagram olayları
//                            Doğrulama: X-Webhook-Secret header'ı, webhook'u kaydederken verdiğiniz secret ile aynı olmalı.
//   POST /webhooks/flow    : Flow API kanalı bot yanıtları (senaryo 14)
//                            Doğrulama: X-Signature = "sha256=" + hex(HMAC-SHA256(secret, X-Timestamp + "." + ham gövde))
//
// Kurallar: adres herkese açık https olmalı; 2xx dönmeyen ya da geç yanıt veren (WhatsApp Business / Web Chat /
// Instagram 10 sn, Flow 5 sn) çağrılar tekrar denenmez. Olayı hızlıca kuyruğa alıp hemen 200 dönün.
// Yerelde denemek için adresinizi bir tünel servisiyle (ör. cloudflared, ngrok) dışarı açın.
// Webhook kaydı ve olay biçimleri: docs/webhooks.md
//
// Çalıştırma (PHP'nin yerleşik sunucusuyla): php -S 0.0.0.0:3000 15-webhook-receiver.php
// Üretimde aynı kodu Laravel/Symfony gibi bir çatının controller'ında kullanın.
require __DIR__ . '/VatanSmsClient.php';

const MAX_SKEW_SECONDS = 300; // Flow imzasında kabul edilen en fazla saat farkı

function verifyChannel(): bool
{
    return hash_equals(env('WEBHOOK_SECRET'), $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '');
}

function verifyFlow(string $rawBody): bool
{
    $timestamp = $_SERVER['HTTP_X_TIMESTAMP'] ?? '';
    if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > MAX_SKEW_SECONDS) {
        return false;
    }
    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, env('FLOW_CALLBACK_SECRET'));
    return hash_equals($expected, $_SERVER['HTTP_X_SIGNATURE'] ?? '');
}

function logLine(string $line): void
{
    file_put_contents('php://stdout', $line . "\n");
}

function handleChannelEvent(array $event): void
{
    $d = $event['data'] ?? [];
    switch ($event['event_type'] ?? '') {
        case 'message.received': // WhatsApp Business
            $text = $d['message_payload']['text_message']['message'] ?? "(tip {$d['message_type']})";
            logLine("[WA Business] {$d['from']} yazdı: {$text}");
            break;
        case 'message.status': // WhatsApp Business serbest mesaj durumu (senaryo 11)
            $error = !empty($d['error_code']) ? " (hata {$d['error_code']})" : '';
            logLine("[WA Business] {$d['message_id']} -> {$d['status']}{$error}");
            break;
        case 'campaign.progress': // WhatsApp Business kampanya mesajı durumu (senaryo 10)
            foreach ($d['completed_reports'] ?? [] as $r) {
                logLine("[WA Business] kampanya {$d['campaign_id']}: {$r['to']} -> {$r['status']}");
            }
            break;
        case 'webchat.message.received':
            $who = $d['visitor_name'] ?: $d['visitor_email'];
            logLine("[Web Chat] sohbet #{$d['chat_id']} {$who}: {$d['text']}");
            break;
        case 'instagram.message.received':
            logLine("[Instagram] {$d['igsid']}: " . ($d['text'] ?: '(medya)'));
            break;
        default:
            logLine('[' . ($event['event_type'] ?? '?') . '] ' . json_encode($d, JSON_UNESCAPED_UNICODE));
    }
}

function handleFlowEvent(array $e): void
{
    // type: text | media | buttons | list | handoff
    $c = $e['contact_id'] ?? '';
    match ($e['type'] ?? '') {
        'text' => logLine("[Flow] {$c} <- {$e['text']}"),
        'buttons' => logLine("[Flow] {$c} <- {$e['buttons']['body']} [" . implode(' | ', array_column($e['buttons']['buttons'], 'title')) . ']'),
        'list' => logLine("[Flow] {$c} <- {$e['list']['body']} (liste)"),
        'media' => logLine("[Flow] {$c} <- {$e['media']['media_type']}: {$e['media']['url']}"),
        'handoff' => logLine("[Flow] {$c}: bot konuşmayı temsilciye devretti"),
        default => null,
    };
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$raw = file_get_contents('php://input');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !in_array($path, ['/webhooks/channel', '/webhooks/flow'], true)) {
    http_response_code(404);
    return;
}

$isChannel = $path === '/webhooks/channel';
if (!($isChannel ? verifyChannel() : verifyFlow($raw))) {
    http_response_code(401);
    return;
}

http_response_code(200);
echo 'ok';

$event = json_decode($raw, true);
if (is_array($event)) {
    $isChannel ? handleChannelEvent($event) : handleFlowEvent($event);
}
