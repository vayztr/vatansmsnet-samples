<?php

namespace App\Console\Commands;

use App\Services\VatanSms\VatanSmsClient;
use App\Services\VatanSms\VatanSmsException;
use Illuminate\Console\Command;

class VatanSmsCheck extends Command
{
    protected $signature = 'vatansms:check';

    protected $description = 'API anahtarını doğrular; SMS başlıklarını ve WhatsApp cihazlarını (reg_id) listeler';

    public function handle(VatanSmsClient $client): int
    {
        try {
            $this->info('SMS başlıklarınız (VATANSMS_SENDER):');
            $senders = $client->senders();
            $senders ? $this->table(['Başlık'], array_map(fn ($s) => [$s['sender']], $senders))
                     : $this->warn('  Tanımlı başlık yok.');

            $this->info('WhatsApp cihazlarınız (VATANSMS_REG_ID):');
            $devices = $client->devices();
            $devices ? $this->table(['reg_id', 'Numara', 'Durum'], array_map(fn ($d) => [
                $d['registration_id'],
                $d['device_number'],
                ! empty($d['logout_date']) ? "bağlantı kopmuş ({$d['logout_date']})" : 'bağlı',
            ], $devices))
                     : $this->warn('  Bağlı cihaz yok.');
        } catch (VatanSmsException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Kurulum tamam: API anahtarınız çalışıyor.');

        return self::SUCCESS;
    }
}
