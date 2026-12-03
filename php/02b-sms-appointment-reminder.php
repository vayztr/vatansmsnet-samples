<?php
// 02b - Randevu hatırlatma (SMS, ileri tarihli) ve iptal
// 1) Randevudan 1 saat önce gidecek kişiye özel SMS'i planlar: POST /api/v1/NtoN
// 2) Randevu iptal edilirse planlanmış SMS'i iptal eder: POST /api/v1/cancel/future-sms
//    İptal edilen gönderimin kredisi hesabınıza iade edilir.
//
// Çalıştırma: php 02b-sms-appointment-reminder.php
require __DIR__ . '/VatanSmsClient.php';

run(function () {
    $client = new VatanSmsClient();

    // Örnek: yarın aynı saatteki randevu için 1 saat önce hatırlatma
    $appointment = new DateTimeImmutable('+1 day');
    $reminderAt = $appointment->modify('-1 hour');

    $scheduled = $client->smsPost('/api/v1/NtoN', [
        'sender' => env('VATANSMS_SENDER'),
        'message_type' => 'turkce',
        'message_content_type' => 'bilgi',
        'send_time' => smsSendTime($reminderAt), // "YYYY-MM-DD HH:mm:ss", Türkiye saati
        'phones' => [
            [
                'phone' => normalizePhone(env('TEST_PHONE')),
                'message' => 'Sayın Ayşe Hanım, ' . substr(smsSendTime($appointment), 0, 16) . ' randevunuzu hatırlatırız.',
            ],
        ],
    ]);

    printJson('Planlama yanıtı', $scheduled);
    // Bu id'yi randevu kaydınızla birlikte saklayın; iptal için gerekir.
    $smsId = $scheduled['id'];

    // --- Randevu iptal edildiğinde ---
    $cancelled = $client->smsPost('/api/v1/cancel/future-sms', ['id' => $smsId]);
    printJson('İptal yanıtı', $cancelled);
    // Not: Gönderim zamanı geçmiş bir SMS iptal edilemez ("cannot cancel past campaigns").
});
