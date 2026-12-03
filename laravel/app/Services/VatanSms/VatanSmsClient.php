<?php

namespace App\Services\VatanSms;

use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * VatanSMS.Net API istemcisi.
 *
 * Kimlik doğrulama farkı bu sınıfın içinde çözülür:
 *  - SMS uçları (/api/v1/*): api_key istek gövdesinde gönderilir.
 *  - WhatsApp uçları: X-Api-Key header'ında gönderilir.
 */
class VatanSmsClient
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.vatansms.net',
        private readonly int $timeout = 30,
    ) {}

    // ------------------------------------------------------------------ SMS

    /** OTP / doğrulama kodu. Her zaman hemen gönderilir. */
    public function sendOtp(string $sender, string $phone, string $message, string $messageType = 'turkce'): array
    {
        return $this->smsPost('/api/v1/otp', [
            'sender' => $sender,
            'message_type' => $messageType,
            'message' => $message,
            'phones' => [Format::phone($phone)],
        ]);
    }

    /**
     * Herkese aynı mesaj (1toN).
     *
     * @param  string[]  $phones
     */
    public function sendSms(
        string $sender,
        array $phones,
        string $message,
        string $messageType = 'turkce',
        string $contentType = 'bilgi',
        ?DateTimeInterface $sendAt = null,
        bool $addCancelLink = false,
    ): array {
        return $this->smsPost('/api/v1/1toN', array_filter([
            'sender' => $sender,
            'message_type' => $messageType,
            'message_content_type' => $contentType,
            'message' => $message,
            'phones' => array_map(Format::phone(...), $phones),
            'send_time' => $sendAt ? Format::smsSendTime($sendAt) : null,
            'add_cancel_link' => $addCancelLink,
        ], fn ($v) => $v !== null));
    }

    /**
     * Kişiye özel mesaj (NtoN).
     *
     * @param  array<string, string>  $messagesByPhone  [telefon => mesaj]
     */
    public function sendSmsNtoN(
        string $sender,
        array $messagesByPhone,
        string $messageType = 'turkce',
        string $contentType = 'bilgi',
        ?DateTimeInterface $sendAt = null,
    ): array {
        $phones = [];
        foreach ($messagesByPhone as $phone => $message) {
            $phones[] = ['phone' => Format::phone((string) $phone), 'message' => $message];
        }

        return $this->smsPost('/api/v1/NtoN', array_filter([
            'sender' => $sender,
            'message_type' => $messageType,
            'message_content_type' => $contentType,
            'send_time' => $sendAt ? Format::smsSendTime($sendAt) : null,
            'phones' => $phones,
        ], fn ($v) => $v !== null));
    }

    /** İleri tarihli SMS'i iptal eder; kredi iade edilir. $id: gönderim yanıtındaki "id". */
    public function cancelScheduledSms(int $id): array
    {
        return $this->smsPost('/api/v1/cancel/future-sms', ['id' => $id]);
    }

    /** Onaylı SMS başlıkları. */
    public function senders(): array
    {
        return $this->smsPost('/api/v1/senders', [])['data'] ?? [];
    }

    // ------------------------------------------------------------- WhatsApp

    /**
     * Kişiye özel WhatsApp mesajları. Her mesaj için ayrı reportId döner.
     *
     * @param  array<string, string>  $messagesByPhone  [telefon => mesaj]
     */
    public function sendWhatsApp(string $regId, array $messagesByPhone, ?DateTimeInterface $sendAt = null): array
    {
        $messages = [];
        foreach ($messagesByPhone as $phone => $message) {
            $messages[] = ['reg_id' => $regId, 'target' => Format::phone((string) $phone), 'message' => $message];
        }

        return $this->decode($this->wp()->post('/bulk/wp/nton', array_filter([
            'messages' => $messages,
            'send_date' => $sendAt ? Format::wpSendDate($sendAt) : null,
        ])));
    }

    /** Bağlı WhatsApp cihazları (registration_id = reg_id). */
    public function devices(): array
    {
        return $this->decode($this->wp()->get('/wp/device'))['data'] ?? [];
    }

    // ------------------------------------------------------------- internals

    private function smsPost(string $path, array $payload): array
    {
        $response = Http::baseUrl($this->baseUrl)
            ->timeout($this->timeout)
            ->acceptJson()
            ->post($path, ['api_key' => $this->apiKey] + $payload);

        return $this->decode($response);
    }

    private function wp(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->timeout($this->timeout)
            ->acceptJson()
            ->withHeaders(['X-Api-Key' => $this->apiKey]);
    }

    private function decode(Response $response): array
    {
        $body = $response->json() ?? $response->body();

        // SMS uçları hata durumunda "status": "ERROR" alanını döner.
        if ($response->failed() || (is_array($body) && ($body['status'] ?? null) === 'ERROR')) {
            throw $this->fail($response);
        }

        return is_array($body) ? $body : ['data' => $body];
    }

    private function fail(Response $response): VatanSmsException
    {
        return new VatanSmsException($response->status(), $response->json() ?? $response->body());
    }
}
