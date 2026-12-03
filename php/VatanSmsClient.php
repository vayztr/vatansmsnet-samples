<?php
// VatanSMS.Net API için küçük istemci. PHP 8.1+ ve curl eklentisi gerektirir, Composer gerekmez.
declare(strict_types=1);

// ---------------------------------------------------------------------------
// .env yükleme (repo kökündeki .env dosyası tüm diller için ortaktır)
// ---------------------------------------------------------------------------
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m) && getenv($m[1]) === false) {
            putenv($m[1] . '=' . trim($m[2], "\"'"));
        }
    }
}

function env(string $name, bool $required = true): string
{
    $value = getenv($name) ?: '';
    if ($required && $value === '') {
        fwrite(STDERR, "HATA: {$name} tanımlı değil. .env.example dosyasını .env olarak kopyalayıp doldurun.\n");
        exit(1);
    }
    return $value;
}

final class ApiError extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly mixed $body)
    {
        parent::__construct("HTTP {$status}: " . self::extractMessage($body));
    }

    // Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır.
    private static function extractMessage(mixed $body): string
    {
        if (is_array($body)) {
            // v1 uçları (WhatsApp Business, Web Chat, Instagram): {message, errors: [{field, code, message}]}
            if (!empty($body['errors']) && is_array($body['errors'])) {
                $details = implode('; ', array_map(
                    fn ($e) => (!empty($e['field']) ? $e['field'] . ': ' : '') . ($e['message'] ?? ''),
                    $body['errors']
                ));
                return ($body['message'] ?? 'Hata') . " ({$details})";
            }
            foreach (['description', 'message', 'data'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    return $body[$key];
                }
            }
            return json_encode($body, JSON_UNESCAPED_UNICODE);
        }
        $text = trim((string) $body);
        if (str_starts_with($text, '<')) {
            return 'JSON olmayan yanıt (HTML); servis geçici olarak erişilemiyor olabilir, biraz sonra tekrar deneyin';
        }
        return mb_strlen($text) > 200 ? mb_substr($text, 0, 200) . '…' : $text;
    }
}

final class VatanSmsClient
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null)
    {
        $this->apiKey = $apiKey ?? env('VATANSMS_API_KEY');
        $this->baseUrl = rtrim($baseUrl ?? (getenv('VATANSMS_BASE_URL') ?: 'https://api.vatansms.net'), '/');
    }

    /** SMS API: api_key istek gövdesinde gönderilir (header yeterli değildir). */
    public function smsPost(string $path, array $payload): array
    {
        return $this->request('POST', $path, json: ['api_key' => $this->apiKey] + $payload);
    }

    /**
     * WhatsApp API: anahtar X-Api-Key header'ında gönderilir.
     * $json: JSON gövde, $form: multipart alanları (CURLFile dahil), $query: query string.
     */
    public function wpRequest(string $method, string $path, ?array $json = null, ?array $form = null, array $query = []): array
    {
        return $this->request($method, $path, $json, $form, $query, ['X-Api-Key: ' . $this->apiKey]);
    }

    /** İkili (binary) yanıt döndüren uçlar için (ör. medya indirme). [içerik, content-type] döner. */
    public function wpDownload(string $path): array
    {
        [$status, $body, $contentType] = $this->curl('GET', $this->baseUrl . $path, ['X-Api-Key: ' . $this->apiKey], null);
        if ($status < 200 || $status >= 300) {
            throw new ApiError($status, $body);
        }
        return [$body, $contentType ?: 'application/octet-stream'];
    }

    private function request(string $method, string $path, ?array $json = null, ?array $form = null, array $query = [], array $headers = []): array
    {
        $url = $this->baseUrl . $path . ($query ? '?' . http_build_query($query) : '');
        $body = null;
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($json, JSON_UNESCAPED_UNICODE);
        } elseif ($form !== null) {
            $body = $form; // dizi verilince curl multipart/form-data gönderir
        }

        [$status, $raw] = $this->curl($method, $url, $headers, $body);
        $decoded = json_decode($raw, true);
        $data = $decoded ?? $raw;

        // SMS uçları hata durumunda "status": "ERROR" alanını döner.
        if ($status < 200 || $status >= 300 || (is_array($data) && ($data['status'] ?? null) === 'ERROR')) {
            throw new ApiError($status, $data);
        }
        return is_array($data) ? $data : ['data' => $data];
    }

    private function curl(string $method, string $url, array $headers, string|array|null $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("Bağlantı hatası: {$error}");
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        return [$status, $raw, $contentType];
    }
}

// ---------------------------------------------------------------------------
// Yardımcılar (bkz. docs/formats.md)
// ---------------------------------------------------------------------------

/** Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567" */
function normalizePhone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) < 10) {
        throw new InvalidArgumentException("Geçersiz numara: {$phone}");
    }
    return '+90' . substr($digits, -10);
}

/** WhatsApp Business numara biçimi: ülke kodu + numara, "+" olmadan: "905551234567" */
function waNumber(string $phone): string
{
    return substr(normalizePhone($phone), 1);
}

/** SMS send_time: "YYYY-MM-DD HH:mm:ss" (Türkiye saati) */
function smsSendTime(DateTimeInterface $date): string
{
    return DateTimeImmutable::createFromInterface($date)
        ->setTimezone(new DateTimeZone('Europe/Istanbul'))
        ->format('Y-m-d H:i:s');
}

/** WhatsApp send_date: RFC 3339, saat dilimiyle: "YYYY-MM-DDTHH:mm:ss+03:00" */
function wpSendDate(DateTimeInterface $date): string
{
    return DateTimeImmutable::createFromInterface($date)
        ->setTimezone(new DateTimeZone('Europe/Istanbul'))
        ->format(DATE_RFC3339);
}

function printJson(string $label, mixed $value): void
{
    echo "\n{$label}:\n" . json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

/** Örnek dosyaları için ortak hata yakalayıcı */
function run(callable $main): void
{
    try {
        $main();
    } catch (ApiError $e) {
        fwrite(STDERR, "\nHATA: {$e->getMessage()}\n");
        if (is_array($e->body)) {
            fwrite(STDERR, json_encode($e->body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
        }
        exit(1);
    }
}
