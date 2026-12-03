<?php

namespace App\Console\Commands;

use App\Services\VatanSms\OtpService;
use Illuminate\Console\Command;

class VatanSmsOtp extends Command
{
    protected $signature = 'vatansms:otp {phone : Kodun gönderileceği numara}';

    protected $description = 'Bir numaraya OTP gönderir ve girilen kodu doğrular (OtpService denemesi)';

    public function handle(OtpService $otp): int
    {
        $result = $otp->send($this->argument('phone'));
        if (! $result['sent']) {
            $this->warn("Yeni kod için {$result['retry_after']} saniye bekleyin.");

            return self::FAILURE;
        }

        $code = $this->ask('SMS ile gelen kodu girin');

        if ($otp->verify($this->argument('phone'), (string) $code)) {
            $this->info('Doğrulandı.');

            return self::SUCCESS;
        }

        $this->error('Kod hatalı veya süresi dolmuş.');

        return self::FAILURE;
    }
}
