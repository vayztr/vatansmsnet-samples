// 03b - Toplu duyuru / kampanya (WhatsApp, görsel veya PDF ekli)
// İki adımlıdır:
//  1. POST /bulk/preview/wp  (multipart/form-data) -> numaraları kontrol eder, krediyi hesaplar, bir "id" döner
//  2. POST /bulk/wp          (JSON: { id })        -> gönderimi başlatır
//
// Önizleme 120 saniye geçerlidir; ikinci adımı bu süre içinde çağırın.
//
// Çalıştırma: go run ./cmd/03b-whatsapp-campaign-with-file [dosya-yolu]
package main

import (
	"fmt"
	"net/http"
	"os"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		phone, err := vatansms.NormalizePhone(vatansms.MustEnv("TEST_PHONE"))
		if err != nil {
			return err
		}
		fields := map[string]string{
			"reg_id":  vatansms.MustEnv("VATANSMS_REG_ID"),
			"message": "Yeni sezon kataloğumuz yayında! Detaylar ekte.",
			// Numaralar virgülle ayrılır ve MUTLAKA "+" ile başlamalıdır, yoksa geçersiz sayılır.
			"numbers":       phone,
			"campaign_name": "Yeni sezon kataloğu",
			"now":           "true",
			"send_speed":    "1",
			// İleri tarih için: "now": "false", "send_date": "2026-12-20T10:00:00+03:00"
		}
		files := map[string]string{}
		if len(os.Args) > 1 {
			files["bulk_wp_file"] = os.Args[1] // isteğe bağlı: ./kampanya.jpg veya ./katalog.pdf
		}
		// Numaraları Excel ile yüklemek için: files["bulk_wp_excel_numbers"] = "numaralar.xlsx"

		var preview struct {
			Data struct {
				ID                      string   `json:"id"`
				CountValidNumbers       int      `json:"count_valid_numbers"`
				CountInvalidNumbers     int      `json:"count_invalid_numbers"`
				CountBlacklistedNumbers int      `json:"count_blacklisted_numbers"`
				Top10InvalidNumbers     []string `json:"top10_invalid_numbers"`
				TotalWPCredit           int      `json:"total_wp_credit"`
				WPCreditAfterSend       int      `json:"wp_credit_after_send"`
			} `json:"data"`
		}
		if err := c.WPMultipart("/bulk/preview/wp", fields, files, &preview); err != nil {
			return err
		}
		p := preview.Data
		fmt.Printf("\nÖnizleme: geçerli %d, geçersiz %d, kara listede %d, harcanacak kredi %d, gönderim sonrası kalan %d\n",
			p.CountValidNumbers, p.CountInvalidNumbers, p.CountBlacklistedNumbers, p.TotalWPCredit, p.WPCreditAfterSend)
		if p.CountInvalidNumbers > 0 {
			fmt.Println("Geçersiz numaralar:", p.Top10InvalidNumbers)
		}
		if p.CountValidNumbers == 0 {
			fmt.Println("Gönderilecek geçerli numara yok, gönderim yapılmadı.")
			return nil
		}

		var sent struct {
			Data struct {
				Message  string `json:"message"`
				ReportID string `json:"report_id"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodPost, "/bulk/wp", nil, map[string]string{"id": p.ID}, &sent); err != nil {
			return err
		}
		vatansms.PrintJSON("Gönderim yanıtı", sent)
		fmt.Printf("\nreport_id: %s\n", sent.Data.ReportID)
		return nil
	})
}
