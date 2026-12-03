// 01 - OTP / doğrulama kodu (SMS)
// Üyelik, giriş (2FA) ve şifre sıfırlama için tek kullanımlık kod gönderir.
//
// Kodu SİZ üretir ve SİZ doğrularsınız: API yalnızca SMS'i iletir.
// Üretilen kodu kendi veritabanınızda/önbelleğinizde kısa bir süreyle (ör. 3 dk) saklayın.
//
// Çalıştırma: go run ./cmd/01-otp
package main

import (
	"crypto/rand"
	"fmt"
	"math/big"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		n, err := rand.Int(rand.Reader, big.NewInt(1_000_000))
		if err != nil {
			return err
		}
		code := fmt.Sprintf("%06d", n.Int64())

		phone, err := vatansms.NormalizePhone(vatansms.MustEnv("TEST_PHONE"))
		if err != nil {
			return err
		}

		var res map[string]any
		err = c.SMSPost("/api/v1/otp", map[string]any{
			"sender":       vatansms.MustEnv("VATANSMS_SENDER"), // onaylı başlığınız, birebir aynı yazılmalı
			"message_type": "turkce",                            // mesajda Türkçe karakter var (ş, ı, ğ...)
			"message":      fmt.Sprintf("Doğrulama kodunuz: %s. Bu kodu kimseyle paylaşmayın.", code),
			"phones":       []string{phone},
			// OTP mesajlarına ret linki eklemeyin (add_cancel_link varsayılan: false)
		}, &res)
		if err != nil {
			return err
		}

		vatansms.PrintJSON("Yanıt", res)
		fmt.Printf("\nGönderilen kod: %s  (rapor id: %v, harcanan kredi: %v)\n", code, res["id"], res["amount"])
		return nil
	})
}
