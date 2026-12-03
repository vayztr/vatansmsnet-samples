// 11 - WhatsApp Business: serbest mesaj (24 saat penceresi içinde)
//
//	POST /api/v1/wabusiness/message/send -> metin, görsel, belge, video, konum veya butonlu mesaj
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//   - Serbest mesaj yalnızca müşterinin size son yazdığı andan itibaren 24 saat içinde gönderilebilir.
//     Pencere dışındaki mesajlar istek anında hata vermez; WhatsApp sonradan "failed" durumu bildirir
//     (message.status webhook'u, error_code 131047). Pencere dışında şablon kullanın (senaryo 10).
//   - to: ülke kodu + numara, "+" olmadan: 905551234567
//   - message_type: 1 metin, 2 görsel, 4 belge, 7 video, 9 konum, 10 butonlu/listeli mesaj
//
// Çalıştırma: go run ./cmd/11-wabusiness-message
package main

import (
	"fmt"
	"net/http"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()
		to, err := vatansms.WANumber(vatansms.MustEnv("TEST_PHONE"))
		if err != nil {
			return err
		}

		var res struct {
			Data struct {
				MessageID string `json:"message_id"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodPost, "/api/v1/wabusiness/message/send", nil, map[string]any{
			"phone_number_id": vatansms.MustEnv("VATANSMS_WABA_PHONE_NUMBER_ID"),
			"to":              to,
			"message_type":    1,
			"payload": map[string]any{
				"text_message": map[string]string{"message": "Merhaba, talebiniz alındı. Size en kısa sürede dönüş yapacağız."},
			},
			// Görsel:  "message_type": 2, "payload": {"image_message": {"url": "https://.../urun.jpg", "caption": "Yeni ürün"}}
			// Belge:   "message_type": 4, "payload": {"document_message": {"url": "https://.../fatura.pdf", "filename": "fatura.pdf"}}
			// Butonlu: "message_type": 10, "payload": {"interactive_buttons_message": {
			//            "body_text": "Randevunuzu onaylıyor musunuz?",
			//            "buttons": [{"id": "evet", "title": "Evet"}, {"id": "hayir", "title": "Hayır"}]}}
		}, &res); err != nil {
			return err
		}

		vatansms.PrintJSON("Yanıt", res)
		// message_id (wamid) ile teslim durumunu message.status webhook'undan takip edin (senaryo 15).
		fmt.Printf("\nmessage_id: %s\n", res.Data.MessageID)
		return nil
	})
}
