// 02b - Randevu hatırlatma (SMS, ileri tarihli) ve iptal
//  1. Randevudan 1 saat önce gidecek kişiye özel SMS'i planlar: POST /api/v1/NtoN
//  2. Randevu iptal edilirse planlanmış SMS'i iptal eder: POST /api/v1/cancel/future-sms
//     İptal edilen gönderimin kredisi hesabınıza iade edilir.
//
// Çalıştırma: go run ./cmd/02b-sms-appointment-reminder
package main

import (
	"fmt"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// Örnek: yarın aynı saatteki randevu için 1 saat önce hatırlatma
		appointment := time.Now().Add(24 * time.Hour)
		reminderAt := appointment.Add(-time.Hour)

		phone, err := vatansms.NormalizePhone(vatansms.MustEnv("TEST_PHONE"))
		if err != nil {
			return err
		}

		var scheduled struct {
			ID int64 `json:"id"`
		}
		var raw map[string]any
		err = c.SMSPost("/api/v1/NtoN", map[string]any{
			"sender":               vatansms.MustEnv("VATANSMS_SENDER"),
			"message_type":         "turkce",
			"message_content_type": "bilgi",
			"send_time":            vatansms.SMSSendTime(reminderAt), // "YYYY-MM-DD HH:mm:ss", Türkiye saati
			"phones": []map[string]string{{
				"phone":   phone,
				"message": fmt.Sprintf("Sayın Ayşe Hanım, %s randevunuzu hatırlatırız.", vatansms.SMSSendTime(appointment)[:16]),
			}},
		}, &raw)
		if err != nil {
			return err
		}
		vatansms.PrintJSON("Planlama yanıtı", raw)
		// Bu id'yi randevu kaydınızla birlikte saklayın; iptal için gerekir.
		scheduled.ID = int64(raw["id"].(float64))

		// --- Randevu iptal edildiğinde ---
		var cancelled map[string]any
		if err := c.SMSPost("/api/v1/cancel/future-sms", map[string]any{"id": scheduled.ID}, &cancelled); err != nil {
			return err
		}
		vatansms.PrintJSON("İptal yanıtı", cancelled)
		// Not: Gönderim zamanı geçmiş bir SMS iptal edilemez ("cannot cancel past campaigns").
		return nil
	})
}
