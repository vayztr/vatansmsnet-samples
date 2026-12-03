<?php

namespace App\Services\VatanSms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * OTP (tek kullanımlık kod) üretir, SMS ile gönderir ve doğrular.
 * API yalnızca SMS'i iletir; kodu üretmek, saklamak ve doğrulamak sizin uygulamanızın işidir.
 */
class OtpService
{
    public function __construct(private readonly VatanSmsClient $client) {}

    /**
     * @return array{sent: bool, retry_after?: int}
     */
    public function send(string $phone): array
    {
        $phone = Format::phone($phone);
        $config = config('vatansms.otp');

        // Aynı numaraya kısa sürede tekrar kod gönderilmesini engelle (SMS bombardımanına karşı)
        $cooldownKey = "otp:cooldown:{$phone}";
        if ($until = Cache::get($cooldownKey)) {
            return ['sent' => false, 'retry_after' => max(1, $until - now()->timestamp)];
        }

        $code = str_pad((string) random_int(0, 10 ** $config['length'] - 1), $config['length'], '0', STR_PAD_LEFT);

        $this->client->sendOtp(
            sender: config('vatansms.sender'),
            phone: $phone,
            message: "Doğrulama kodunuz: {$code}. Bu kodu kimseyle paylaşmayın.",
        );

        // Kodu düz metin değil hash olarak sakla
        Cache::put("otp:code:{$phone}", ['hash' => Hash::make($code), 'attempts' => 0], $config['ttl_seconds']);
        Cache::put($cooldownKey, now()->timestamp + $config['resend_after_seconds'], $config['resend_after_seconds']);

        return ['sent' => true];
    }

    public function verify(string $phone, string $code): bool
    {
        $phone = Format::phone($phone);
        $key = "otp:code:{$phone}";
        $entry = Cache::get($key);

        if (! $entry) {
            return false; // süresi dolmuş ya da hiç gönderilmemiş
        }

        if ($entry['attempts'] >= config('vatansms.otp.max_attempts')) {
            Cache::forget($key);

            return false;
        }

        if (! Hash::check($code, $entry['hash'])) {
            $entry['attempts']++;
            Cache::put($key, $entry, config('vatansms.otp.ttl_seconds'));

            return false;
        }

        Cache::forget($key); // kod tek kullanımlıktır

        return true;
    }
}
