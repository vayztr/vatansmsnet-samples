// 03a - Toplu duyuru / kampanya (SMS, herkese aynı mesaj, ret linkli)
// POST /api/v1/1toN
//
// Ticari içerikli (kampanya, reklam) mesajlarda:
//   - message_content_type: "ticari" gönderin. İYS izni olmayan numaralar gönderime otomatik olarak dahil edilmez.
//     Listedeki numaraların hiçbirinin izni yoksa "gönderilecek numara bulunamadı" hatası döner ve kredi harcanmaz.
//   - add_cancel_link: true ile mesaja ret linki eklenir. Linke tıklayan numara engellenir
//     ve sonraki gönderimlerinize dahil edilmez.
//     Ret linki için hesabınızda aktif "ret linki" paketi olmalıdır; yoksa "cancel link aktif değil" hatası döner.
//
// Çalıştırma: go run ./cmd/03a-sms-campaign
package main

import (
	"fmt"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const addCancelLink = true // hesabınızda ret linki paketi yoksa false yapın

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// Kendi listenizden gelen numaralar. Aynı istekte çok sayıda numara gönderebilirsiniz.
		recipients := []string{vatansms.MustEnv("TEST_PHONE")}
		phones := make([]string, 0, len(recipients))
		for _, r := range recipients {
			p, err := vatansms.NormalizePhone(r)
			if err != nil {
				return err
			}
			phones = append(phones, p)
		}

		var res map[string]any
		err := c.SMSPost("/api/v1/1toN", map[string]any{
			"sender":               vatansms.MustEnv("VATANSMS_SENDER"),
			"message_type":         "turkce",
			"message_content_type": "ticari",
			"message":              "Hafta sonuna özel tüm ürünlerde %20 indirim! Kod: HAFTASONU20",
			"phones":               phones,
			"add_cancel_link":      addCancelLink,
			// "send_time": "2026-12-20 10:00:00", // ileri tarihli gönderim (Türkiye saati)
		}, &res)
		if err != nil {
			return err
		}

		vatansms.PrintJSON("Yanıt", res)
		fmt.Printf("\nGeçerli numara: %v, harcanan kredi: %v, kalan kredi: %v\n", res["numberCount"], res["amount"], res["quantity"])
		return nil
	})
}
