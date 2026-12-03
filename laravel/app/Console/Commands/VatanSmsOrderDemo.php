<?php

namespace App\Console\Commands;

use App\Notifications\OrderShipped;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class VatanSmsOrderDemo extends Command
{
    protected $signature = 'vatansms:order {phone : Bildirimin gideceği numara} {--sms : WhatsApp yerine SMS ile gönder}';

    protected $description = 'OrderShipped bildirimini bir numaraya gönderir (bildirim kanalı denemesi)';

    public function handle(): int
    {
        $channel = $this->option('sms') ? 'sms' : 'whatsapp';

        // Gerçek uygulamada: $user->notify(new OrderShipped(...));
        // Burada model olmadan doğrudan numaraya gönderiyoruz. notifyNow kuyruğu atlar.
        Notification::route('vatanSms', $this->argument('phone'))
            ->route('vatanWhatsApp', $this->argument('phone'))
            ->notifyNow(new OrderShipped('SP-10023', 'Yurtiçi Kargo', '7300123456', $channel));

        $this->info("Bildirim gönderildi ({$channel}).");

        return self::SUCCESS;
    }
}
