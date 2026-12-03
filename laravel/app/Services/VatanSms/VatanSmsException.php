<?php

namespace App\Services\VatanSms;

use RuntimeException;

class VatanSmsException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly mixed $body)
    {
        parent::__construct("VatanSMS API hatası (HTTP {$status}): ".self::extractMessage($body));
    }

    /** Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır. */
    private static function extractMessage(mixed $body): string
    {
        if (is_array($body)) {
            foreach (['description', 'message', 'data'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    return $body[$key];
                }
            }

            return json_encode($body, JSON_UNESCAPED_UNICODE);
        }

        return (string) $body;
    }
}
