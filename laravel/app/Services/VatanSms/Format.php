<?php

namespace App\Services\VatanSms;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Numara ve tarih biçimleri (bkz. docs/formats.md). */
final class Format
{
    /** Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567" */
    public static function phone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) < 10) {
            throw new InvalidArgumentException("Geçersiz numara: {$phone}");
        }

        return '+90'.substr($digits, -10);
    }

    /** SMS send_time: "YYYY-MM-DD HH:mm:ss" (Türkiye saati) */
    public static function smsSendTime(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->setTimezone('Europe/Istanbul')->format('Y-m-d H:i:s');
    }

    /** WhatsApp send_date: RFC 3339, saat dilimiyle: "YYYY-MM-DDTHH:mm:ss+03:00" */
    public static function wpSendDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->setTimezone('Europe/Istanbul')->format(DATE_RFC3339);
    }
}
