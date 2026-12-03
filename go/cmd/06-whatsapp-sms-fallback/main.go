// 06 - WhatsApp → SMS yedekli gönderim
//  1. POST /bulk/wp/nton                 -> mesajları WhatsApp ile gönderir (her mesaja bir reportId)
//  2. GET  /reports?source=1&report_id=  -> her mesajın durumunu kesinleşene kadar sorgular
//  3. POST /api/v1/NtoN                  -> WhatsApp'a ulaşmayan numaralara aynı mesajı SMS ile gönderir
//
// WhatsApp durumları (docs/status-codes.md):
//
//	1 Başarılı | 2 Başarısız | 3 Numara WhatsApp kullanmıyor | 4 Beklemede | 5 Duraklatıldı
//
// 2 ve 3 durumundaki mesajların WhatsApp kredisi otomatik iade edilir; bu örnek onları SMS ile tekrar gönderir.
//
// Gerçek uygulamada reportId'leri veritabanınıza kaydedip sorgulamayı arka plandaki bir işte (cron/queue) yapın;
// bu örnek anlaşılır olması için tek seferde bekler.
//
// Çalıştırma: go run ./cmd/06-whatsapp-sms-fallback
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const (
	pollInterval = 15 * time.Second // sorgulama aralığı
	maxWait      = 10 * time.Minute // en fazla bekleme süresi
)

var (
	finalStates    = map[int]bool{1: true, 2: true, 3: true}
	fallbackStates = map[int]bool{2: true, 3: true}
)

type msg struct{ Phone, Text string }

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// Gönderilecek mesajlar (örnek veri)
		phone, err := vatansms.NormalizePhone(vatansms.MustEnv("TEST_PHONE"))
		if err != nil {
			return err
		}
		messages := []msg{{phone, "Randevunuz yarın saat 15:00'te. İptal için bizi arayın."}}

		// 1) WhatsApp ile gönder
		items := []map[string]string{}
		for _, m := range messages {
			items = append(items, map[string]string{"reg_id": vatansms.MustEnv("VATANSMS_REG_ID"), "target": m.Phone, "message": m.Text})
		}
		var sent struct {
			Reports []struct {
				ReportID string `json:"reportId"`
			} `json:"reports"`
		}
		if err := c.WP(http.MethodPost, "/bulk/wp/nton", nil, map[string]any{"messages": items}, &sent); err != nil {
			return err
		}

		// reportId -> mesaj eşlemesi (yanıt, gönderilen sırayla her mesaj için bir rapor döner)
		pending := map[string]msg{}
		for i, r := range sent.Reports {
			pending[r.ReportID] = messages[i]
		}
		fmt.Printf("%d WhatsApp mesajı gönderildi, sonuçlar bekleniyor...\n", len(pending))

		// 2) Durumları kesinleşene kadar sorgula
		var fallback []msg
		deadline := time.Now().Add(maxWait)
		for len(pending) > 0 && time.Now().Before(deadline) {
			time.Sleep(pollInterval)
			for reportID, m := range pending {
				var res struct {
					WP []struct {
						State int `json:"state"`
					} `json:"wp"`
				}
				if err := c.WP(http.MethodGet, "/reports", url.Values{"source": {"1"}, "report_id": {reportID}}, nil, &res); err != nil {
					return err
				}
				state := 4
				if len(res.WP) > 0 {
					state = res.WP[0].State
				}
				if !finalStates[state] {
					continue
				}
				delete(pending, reportID)
				if fallbackStates[state] {
					fallback = append(fallback, m)
				}
				fmt.Printf("  %s: durum %d\n", m.Phone, state)
			}
		}

		// Süre dolduğunda hâlâ bekleyen mesajlar için SMS gönderilmez: WhatsApp mesajı daha sonra
		// iletilirse kişiye aynı mesaj iki kez ulaşır. Bunları bir sonraki kontrolde tekrar sorgulayın.
		for _, m := range pending {
			fmt.Printf("  %s: hâlâ beklemede\n", m.Phone)
		}

		// 3) WhatsApp'a ulaşamayanlara SMS gönder
		if len(fallback) == 0 {
			fmt.Println("\nSMS ile tekrar gönderilecek numara yok.")
			return nil
		}
		phones := []map[string]string{}
		for _, m := range fallback {
			phones = append(phones, map[string]string{"phone": m.Phone, "message": m.Text})
		}
		var sms map[string]any
		if err := c.SMSPost("/api/v1/NtoN", map[string]any{
			"sender":               vatansms.MustEnv("VATANSMS_SENDER"),
			"message_type":         "turkce",
			"message_content_type": "bilgi",
			"phones":               phones,
		}, &sms); err != nil {
			return err
		}
		vatansms.PrintJSON(fmt.Sprintf("\n%d numaraya SMS gönderildi", len(fallback)), sms)
		return nil
	})
}
