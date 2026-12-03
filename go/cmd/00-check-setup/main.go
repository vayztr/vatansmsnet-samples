// 00 - Kurulum kontrolü
// API anahtarınızın çalıştığını doğrular. .env dosyasına yazmanız gereken
// SMS başlığını (VATANSMS_SENDER) ve WhatsApp cihazının reg_id değerini (VATANSMS_REG_ID) listeler.
//
// Çalıştırma: go run ./cmd/00-check-setup
package main

import (
	"fmt"
	"net/http"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// SMS başlıkları: POST /api/v1/senders  (api_key gövdede)
		var senders struct {
			Data []struct {
				Sender string `json:"sender"`
			} `json:"data"` // kayıt yoksa null döner
		}
		if err := c.SMSPost("/api/v1/senders", nil, &senders); err != nil {
			return err
		}
		fmt.Println("\nSMS başlıklarınız (VATANSMS_SENDER):")
		if len(senders.Data) == 0 {
			fmt.Println("  - Tanımlı başlık yok. Panelden başlık başvurusu yapın.")
		}
		for _, s := range senders.Data {
			fmt.Printf("  - %s\n", s.Sender)
		}

		// WhatsApp cihazları: GET /wp/device  (X-Api-Key header)
		var devices struct {
			Data []struct {
				RegistrationID string `json:"registration_id"`
				DeviceNumber   string `json:"device_number"`
				LogoutDate     string `json:"logout_date"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/wp/device", nil, nil, &devices); err != nil {
			return err
		}
		fmt.Println("\nWhatsApp cihazlarınız (VATANSMS_REG_ID):")
		if len(devices.Data) == 0 {
			fmt.Println("  - Bağlı cihaz yok. Panelden WhatsApp numaranızı bağlayın.")
		}
		for _, d := range devices.Data {
			status := "bağlı"
			if d.LogoutDate != "" {
				status = fmt.Sprintf("bağlantı kopmuş (%s)", d.LogoutDate)
			}
			fmt.Printf("  - reg_id: %s  numara: %s  durum: %s\n", d.RegistrationID, d.DeviceNumber, status)
		}

		fmt.Println("\nKurulum tamam: API anahtarınız çalışıyor.")
		return nil
	})
}
