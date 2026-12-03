<?php

namespace App\Notifications;

use App\Notifications\Channels\VatanSmsChannel;
use App\Notifications\Channels\VatanSmsMessage;
use App\Notifications\Channels\VatanWhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Örnek bildirim: sipariş kargoya verildi.
 *
 *   $user->notify(new OrderShipped('SP-10023', 'Yurtiçi Kargo', '7300123456'));
 *
 * ShouldQueue sayesinde kuyrukta gönderilir; isteğiniz API yanıtını beklemez.
 * (Kuyruk için: php artisan queue:work)
 */
class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $orderNo,
        public string $cargo,
        public string $trackingNo,
        public string $channel = 'whatsapp', // whatsapp | sms
    ) {}

    public function via(object $notifiable): array
    {
        return [$this->channel === 'sms' ? VatanSmsChannel::class : VatanWhatsAppChannel::class];
    }

    public function toVatanWhatsApp(object $notifiable): string
    {
        $name = $notifiable->name ?? 'Değerli müşterimiz';

        return "Merhaba {$name}, {$this->orderNo} numaralı siparişiniz kargoya verildi.\n"
            ."Kargo: {$this->cargo}\nTakip no: {$this->trackingNo}";
    }

    public function toVatanSms(object $notifiable): VatanSmsMessage
    {
        return VatanSmsMessage::create(
            "{$this->orderNo} numaralı siparişiniz {$this->cargo} ile kargoya verildi. Takip no: {$this->trackingNo}"
        );
    }
}
