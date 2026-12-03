"""01 - OTP / doğrulama kodu (SMS)

Üyelik, giriş (2FA) ve şifre sıfırlama için tek kullanımlık kod gönderir.

Kodu SİZ üretir ve SİZ doğrularsınız: API yalnızca SMS'i iletir.
Üretilen kodu kendi veritabanınızda/önbelleğinizde kısa bir süreyle (ör. 3 dk) saklayın.

Çalıştırma: python 01_otp.py
"""
import secrets

from vatansms_client import env, normalize_phone, print_json, run, sms_post


def main() -> None:
    code = f"{secrets.randbelow(1_000_000):06d}"

    response = sms_post("/api/v1/otp", {
        "sender": env("VATANSMS_SENDER"),  # onaylı başlığınız, birebir aynı yazılmalı
        "message_type": "turkce",          # mesajda Türkçe karakter var (ş, ı, ğ...)
        "message": f"Doğrulama kodunuz: {code}. Bu kodu kimseyle paylaşmayın.",
        "phones": [normalize_phone(env("TEST_PHONE"))],
        # OTP mesajlarına ret linki eklemeyin (add_cancel_link varsayılan: false)
    })

    print_json("Yanıt", response)
    print(f"\nGönderilen kod: {code}  (rapor id: {response.get('id')}, harcanan kredi: {response.get('amount')})")


if __name__ == "__main__":
    run(main)
