<?php

namespace App\Notifications\Channels;

use App\Services\VatanSms\VatanSmsClient;
use Illuminate\Notifications\Notification;

/**
 * Laravel bildirim kanalı: SMS.
 *
 * Kullanım:
 *   - Bildiriminizin via() metoduna VatanSmsChannel::class ekleyin,
 *   - toVatanSms($notifiable) metodundan VatanSmsMessage döndürün,
 *   - Modelinize routeNotificationForVatanSms() ekleyerek telefon alanını belirtin.
 */
class VatanSmsChannel
{
    public function __construct(private readonly VatanSmsClient $client) {}

    public function send(object $notifiable, Notification $notification): ?array
    {
        $phone = $notifiable->routeNotificationFor('vatanSms', $notification);
        if (! $phone) {
            return null;
        }

        /** @var VatanSmsMessage $message */
        $message = $notification->toVatanSms($notifiable);

        return $this->client->sendSms(
            sender: $message->sender ?? config('vatansms.sender'),
            phones: [$phone],
            message: $message->content,
            messageType: $message->messageType,
            contentType: $message->contentType,
        );
    }
}
