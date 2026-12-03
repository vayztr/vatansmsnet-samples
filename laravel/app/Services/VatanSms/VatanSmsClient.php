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

    /**
     * SMS gönderiminin numara bazında sonucu. $id: gönderim yanıtındaki "id".
     * status_description: "İletim başarılı." | "İletim başarısız. ..." | "" (sonuç henüz kesinleşmedi)
     *
     * @return array<int, array{id: int, phone: string, message: string, status_description: string, result_time: string, created_at: string}>
     */
    public function smsReport(int $id): array
    {
        return $this->smsPost('/api/v1/report/detail', ['report_id' => $id])['data'] ?? [];
    }

    /** SMS gönderim özeti (count, success, fail ...). Bulunamazsa null. */
    public function smsReportSummary(int $id): ?array
    {
        $data = $this->smsPost('/api/v1/report/single', ['report_id' => $id])['data'] ?? [];

        return ($data['id'] ?? 0) !== 0 ? $data : null; // bulunamayan id için boş özet döner
    }

    /** SMS kredisi. */
    public function smsCredit(): int
    {
        return (int) ($this->smsPost('/api/v1/user/information', [])['data']['credit'] ?? 0);
    }

    // ------------------------------------------------------------ Kara liste

    /** Numarayı kara listeye ekler (ülke koduyla gönderilir). */
    public function addToBlacklist(string $phone): void
    {
        $this->smsPost('/api/v1/add/blacklist', ['phone' => Format::phone($phone)]);
    }

    /** Numarayı kara listeden çıkarır. */
    public function removeFromBlacklist(string $phone): void
    {
        $this->smsPost('/api/v1/delete/blacklist', ['phone' => Format::phone($phone)]);
    }

    /**
     * Kara listedeki numaralar, "+905551234567" biçiminde.
     *
     * @return string[]
     */
    public function blacklist(): array
    {
        $entries = $this->smsPost('/api/v1/blacklists', [])['data'] ?? [];

        return array_map(fn ($e) => '+'.$e['country_code'].$e['phone'], $entries);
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

    /**
     * WhatsApp gönderiminin numara bazında sonucu. $reportId: sendWhatsApp yanıtındaki reports[].reportId.
     * state: 1 Başarılı, 2 Başarısız, 3 WhatsApp kullanmıyor, 4 Beklemede, 5 Duraklatıldı
     */
    public function whatsAppReport(string $reportId): array
    {
        $body = $this->decode($this->wp()->get('/reports', ['source' => 1, 'report_id' => $reportId, 'page' => 1, 'count' => 100]));

        return $body['wp'] ?? [];
    }

    /** WhatsApp kredisi. */
    public function whatsAppCredit(): int
    {
        return (int) ($this->decode($this->wp()->get('/user/detail'))['data']['wp_credit'] ?? 0);
    }

    /** Bağlı WhatsApp cihazları (registration_id = reg_id). */
    public function devices(): array
    {
        return $this->decode($this->wp()->get('/wp/device'))['data'] ?? [];
    }

    // -------------------------------------------------------- Alt kullanıcı

    /** Alt kullanıcılar (yoksa boş dizi). */
    public function subUsers(): array
    {
        return $this->decode($this->wp()->get('/subuser'))['data'] ?? [];
    }

    public function subUser(int $id): array
    {
        return $this->decode($this->wp()->get("/subuser/{$id}"))['data'];
    }

    /**
     * Alt kullanıcı oluşturur ve id'sini döndürür (API id döndürmediği için listeden username ile bulunur).
     *
     * sms_credit_limit / wp_credit_limit ana hesaptan düşülür; senders = ana hesabın başlık id'leri.
     *
     * @param  array{name: string, surname: string, username: string, password: string, phone: string, email: string, sms_credit_limit?: int, wp_credit_limit?: int, senders?: int[]}  $data
     */
    public function createSubUser(array $data): int
    {
        $data['phone'] = Format::phone($data['phone']);
        $this->decode($this->wp()->post('/subuser', $data));

        foreach ($this->subUsers() as $user) {
            if ($user['username'] === $data['username']) {
                return (int) $user['id'];
            }
        }

        throw new VatanSmsException(404, 'Oluşturulan alt kullanıcı listede bulunamadı.');
    }

    /**
     * Tam güncelleme: name, surname, username, phone, email her seferinde gönderilmelidir.
     * senders alt kullanıcının başlıklarını TAMAMEN değiştirir (ana hesap başlık id'leri).
     */
    public function updateSubUser(int $id, array $data): array
    {
        $data['phone'] = Format::phone($data['phone']);

        return $this->decode($this->wp()->put("/subuser/{$id}", $data))['data'];
    }

    /** Alt kullanıcıyı siler; kalan krediler ana hesaba iade edilir. */
    public function deleteSubUser(int $id): string
    {
        return (string) $this->decode($this->wp()->delete("/subuser/{$id}"))['data'];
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
