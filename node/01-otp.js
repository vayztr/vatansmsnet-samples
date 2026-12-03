// 01 - OTP / doğrulama kodu (SMS)
// Üyelik, giriş (2FA) ve şifre sıfırlama için tek kullanımlık kod gönderir.
//
// Kodu SİZ üretir ve SİZ doğrularsınız: API yalnızca SMS'i iletir.
// Üretilen kodu kendi veritabanınızda/önbelleğinizde kısa bir süreyle (ör. 3 dk) saklayın.
//
// Çalıştırma: node 01-otp.js
import { randomInt } from 'node:crypto';
import { smsPost, env, normalizePhone, printJson, run } from './lib/client.js';

run(async () => {
  const code = String(randomInt(0, 1_000_000)).padStart(6, '0');

  const response = await smsPost('/api/v1/otp', {
    sender: env('VATANSMS_SENDER'),        // onaylı başlığınız, birebir aynı yazılmalı
    message_type: 'turkce',                // mesajda Türkçe karakter var (ş, ı, ğ...)
    message: `Doğrulama kodunuz: ${code}. Bu kodu kimseyle paylaşmayın.`,
    phones: [normalizePhone(env('TEST_PHONE'))],
    // OTP mesajlarına ret linki eklemeyin (add_cancel_link varsayılan: false)
  });

  printJson('Yanıt', response);
  console.log(`\nGönderilen kod: ${code}  (rapor id: ${response.id}, harcanan kredi: ${response.amount})`);
});
