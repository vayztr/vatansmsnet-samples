<?php

namespace App\Notifications\Channels;

/** Bir bildirimin SMS içeriği. Bildirim sınıfınızın toVatanSms() metodundan döndürün. */
class VatanSmsMessage
{
    public string $messageType = 'turkce';     // normal | turkce | unicode

    public string $contentType = 'bilgi';      // bilgi | ticari

    public ?string $sender = null;             // boşsa config('vatansms.sender')

    public function __construct(public string $content) {}

    public static function create(string $content): self
    {
        return new self($content);
    }

    public function sender(string $sender): self
    {
        $this->sender = $sender;

        return $this;
    }

    public function commercial(): self
    {
        $this->contentType = 'ticari';

        return $this;
    }

    public function messageType(string $type): self
    {
        $this->messageType = $type;

        return $this;
    }
}
