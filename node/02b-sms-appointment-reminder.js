// 02b - Randevu hatırlatma (SMS, ileri tarihli) ve iptal
// 1) Randevudan 1 saat önce gidecek kişiye özel SMS'i planlar: POST /api/v1/NtoN
// 2) Randevu iptal edilirse planlanmış SMS'i iptal eder: POST /api/v1/cancel/future-sms
//    İptal edilen gönderimin kredisi hesabınıza iade edilir.
//
// Çalıştırma: node 02b-sms-appointment-reminder.js
import { smsPost, env, normalizePhone, smsSendTime, printJson, run } from './lib/client.js';

run(async () => {
  // Örnek: yarın 15:00'teki randevu için 14:00'te hatırlatma
  const appointment = new Date(Date.now() + 24 * 60 * 60 * 1000);
  const reminderAt = new Date(appointment.getTime() - 60 * 60 * 1000);

  const scheduled = await smsPost('/api/v1/NtoN', {
    sender: env('VATANSMS_SENDER'),
    message_type: 'turkce',
    message_content_type: 'bilgi',
    send_time: smsSendTime(reminderAt), // "YYYY-MM-DD HH:mm:ss", Türkiye saati
    phones: [
      {
        phone: normalizePhone(env('TEST_PHONE')),
        message: `Sayın Ayşe Hanım, ${smsSendTime(appointment).slice(0, 16)} randevunuzu hatırlatırız.`,
      },
    ],
  });

  printJson('Planlama yanıtı', scheduled);
  // Bu id'yi randevu kaydınızla birlikte saklayın; iptal için gerekir.
  const smsId = scheduled.id;

  // --- Randevu iptal edildiğinde ---
  const cancelled = await smsPost('/api/v1/cancel/future-sms', { id: smsId });
  printJson('İptal yanıtı', cancelled);
  // Not: Gönderim zamanı geçmiş bir SMS iptal edilemez ("cannot cancel past campaigns").
});
