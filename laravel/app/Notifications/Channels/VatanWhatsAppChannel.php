<?php

namespace App\Notifications\Channels;

use App\Services\VatanSms\VatanSmsClient;
use Illuminate\Notifications\Notification;

/**
 * Laravel bildirim kanalı: WhatsApp.
 *
 * Kullanım:
 *   - Bildiriminizin via() metoduna VatanWhatsAppChannel::class ekleyin,
 *   - toVatanWhatsApp($notifiable) metodundan mesaj metnini (string) döndürün,
 *   - Modelinize routeNotificationForVatanWhatsApp() ekleyerek telefon alanını belirtin.
 */
class VatanWhatsAppChannel
{
    public function __construct(private readonly VatanSmsClient $client) {}

    public function send(object $notifiable, Notification $notification): ?array
    {
        $phone = $notifiable->routeNotificationFor('vatanWhatsApp', $notification);
        if (! $phone) {
            return null;
        }

        return $this->client->sendWhatsApp(
            regId: config('vatansms.reg_id'),
            messagesByPhone: [$phone => $notification->toVatanWhatsApp($notifiable)],
        );
    }
}
