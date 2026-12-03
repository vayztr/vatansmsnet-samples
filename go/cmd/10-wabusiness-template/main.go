// 10 - WhatsApp Business: onaylı şablonla gönderim ve kampanya raporu (resmi WhatsApp API'si)
//
//	POST /api/v1/wabusiness/template/send          -> şablonla kampanya oluşturur (her alıcıya kendi değişkenleri)
//	GET  /api/v1/wabusiness/campaigns/:id/reports  -> alıcı bazında gönderim durumu
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//   - business_device_id: Panel > WhatsApp Business > Numaralarım sayfasındaki "Phone Number ID" (metin).
//   - template_id: onaylı (APPROVED) şablonun Meta kimliği.
//   - Şablon değişkenleri (params.body) şablondaki sırayla verilir: {{1}}, {{2}} ...
//   - Gönderim hızı için requests_per_minute veya complete_in_seconds zorunludur.
//   - Kara listedeki numaralar atlanır ve yanıtta "warnings" olarak döner.
//
// Çalıştırma: go run ./cmd/10-wabusiness-template
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

var reportStatus = map[int]string{1: "Bekliyor", 2: "Gönderildi", 3: "Başarısız", 4: "İletildi", 5: "Okundu", 6: "Kuyrukta"}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// Örnek şablon gövdesi: "Merhaba {{1}}, {{2}} numaralı siparişiniz kargoya verildi."
		to, err := vatansms.WANumber(vatansms.MustEnv("TEST_PHONE")) // 905551234567
		if err != nil {
			return err
		}

		var res struct {
			Data struct {
				CampaignID uint `json:"campaign_id"`
			} `json:"data"`
			Warnings []struct {
				To      string `json:"to"`
				Message string `json:"message"`
			} `json:"warnings"`
		}
		if err := c.WP(http.MethodPost, "/api/v1/wabusiness/template/send", nil, map[string]any{
			"business_device_id":  vatansms.MustEnv("VATANSMS_WABA_PHONE_NUMBER_ID"),
			"template_id":         vatansms.MustEnv("VATANSMS_WABA_TEMPLATE_ID"),
			"campaign_name":       "Kargo bildirimi",
			"requests_per_minute": 60,
			// "send_date": "2026-12-20T10:00:00+03:00", // ileri tarihli gönderim
			// Görsel başlıklı şablonlarda: "image_url": "https://.../urun.jpg"
			"recipients": []map[string]any{{
				"to":     to,
				"params": map[string]any{"body": []map[string]string{{"value": "Ayşe"}, {"value": "SP-10023"}}}, // {{1}}, {{2}}
			}},
		}, &res); err != nil {
			return err
		}
		vatansms.PrintJSON("Yanıt", res)
		for _, w := range res.Warnings {
			fmt.Printf("Atlandı: %s (%s)\n", w.To, w.Message)
		}

		// Kampanya kuyruğa alınır; birkaç saniye sonra alıcı bazındaki durumu sorgula.
		// Kesin sonuçlar (iletildi/okundu/başarısız) için webhook kullanın: senaryo 15.
		time.Sleep(10 * time.Second)
		var reports struct {
			Data struct {
				Reports []struct {
					To     string `json:"to"`
					Status int    `json:"status"`
					Error  string `json:"error"`
				} `json:"reports"`
			} `json:"data"`
		}
		path := fmt.Sprintf("/api/v1/wabusiness/campaigns/%d/reports", res.Data.CampaignID)
		if err := c.WP(http.MethodGet, path, url.Values{"count": {"50"}}, nil, &reports); err != nil {
			return err
		}
		fmt.Printf("\nKampanya %d raporu:\n", res.Data.CampaignID)
		for _, r := range reports.Data.Reports {
			status, ok := reportStatus[r.Status]
			if !ok {
				status = fmt.Sprint(r.Status)
			}
			if r.Error != "" {
				status += " (" + r.Error + ")"
			}
			fmt.Printf("  %s: %s\n", r.To, status)
		}
		return nil
	})
}
