// 05 - Raporlama ve bakiye takibi
//  1. Bakiye: SMS kredisi (POST /api/v1/user/information) ve WhatsApp kredisi (GET /user/detail)
//  2. SMS: son 7 günün gönderimleri (POST /api/v1/report/between) ve bir gönderimin
//     numara bazında sonucu (POST /api/v1/report/detail)
//  3. WhatsApp: son gönderimler (GET /reports/multi) ve bir gönderimin numara bazında sonucu (GET /reports)
//
// Durum kodları ve hangi kimliğin hangi uçla sorgulanacağı: docs/status-codes.md
// SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır.
//
// Çalıştırma: go run ./cmd/05-reports-and-balance [sms-id] [whatsapp-report-id]
//
//	sms-id             : SMS gönderim yanıtındaki "id" (ör. 14528263)
//	whatsapp-report-id : WhatsApp gönderim yanıtındaki "reportId" / "report_id"
//
// Verilmezse son gönderimler kullanılır.
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"os"
	"strconv"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

var wpStates = map[int]string{1: "Başarılı", 2: "Başarısız", 3: "WhatsApp kullanmıyor", 4: "Beklemede", 5: "Duraklatıldı"}

func wpState(s int) string {
	if v, ok := wpStates[s]; ok {
		return v
	}
	return strconv.Itoa(s)
}

// report/between start_date / end_date UTC olarak yorumlanır ("YYYY-MM-DD HH:mm:ss").
// Yanıttaki tarihler ise Türkiye saatiyle döner.
func utc(t time.Time) string { return t.UTC().Format("2006-01-02 15:04:05") }

type smsSummary struct {
	ID        int64  `json:"id"`
	Sender    string `json:"sender"`
	Count     int    `json:"count"`
	Success   int    `json:"success"`
	Fail      int    `json:"fail"`
	CreatedAt string `json:"created_at"`
}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// 1) Bakiye
		var info struct {
			Data struct {
				Credit int `json:"credit"`
			} `json:"data"`
		}
		if err := c.SMSPost("/api/v1/user/information", nil, &info); err != nil {
			return err
		}
		var detail struct {
			Data struct {
				WPCredit int `json:"wp_credit"`
			} `json:"data"` // hesap bilgileri de döner; yalnızca kredileri kullanıyoruz
		}
		if err := c.WP(http.MethodGet, "/user/detail", nil, nil, &detail); err != nil {
			return err
		}
		fmt.Printf("SMS kredisi: %d   WhatsApp kredisi: %d\n", info.Data.Credit, detail.Data.WPCredit)

		// 2) SMS raporları
		now := time.Now()
		var between struct {
			Data []smsSummary `json:"data"` // gönderim yoksa null döner
		}
		if err := c.SMSPost("/api/v1/report/between", map[string]any{
			"start_date": utc(now.Add(-7 * 24 * time.Hour)),
			"end_date":   utc(now),
		}, &between); err != nil {
			return err
		}
		fmt.Printf("\nSon 7 günde %d SMS gönderimi:\n", len(between.Data))
		for i, s := range between.Data {
			if i == 5 {
				break
			}
			fmt.Printf("  id %d | %s | %d numara, %d başarılı, %d başarısız | %s\n", s.ID, s.CreatedAt, s.Count, s.Success, s.Fail, s.Sender)
		}

		var smsID int64
		if len(os.Args) > 1 {
			id, err := strconv.ParseInt(os.Args[1], 10, 64)
			if err != nil {
				return err
			}
			smsID = id
		} else if len(between.Data) > 0 {
			smsID = between.Data[0].ID
		}
		if smsID != 0 {
			var rows struct {
				Data []struct {
					Phone             string `json:"phone"`
					StatusDescription string `json:"status_description"`
				} `json:"data"`
			}
			if err := c.SMSPost("/api/v1/report/detail", map[string]any{"report_id": smsID}, &rows); err != nil {
				return err
			}
			fmt.Printf("\nSMS %d numara bazında sonuç:\n", smsID)
			for _, r := range rows.Data {
				status := r.StatusDescription
				if status == "" {
					status = "Sonuç bekleniyor"
				}
				fmt.Printf("  %s: %s\n", r.Phone, status)
			}
		}

		// 3) WhatsApp raporları
		var multi struct {
			WP []struct {
				ReportID     string `json:"report_id"`
				CampaignName string `json:"campaign_name"`
				TotalCount   int    `json:"total_count"`
				Success      int    `json:"success"`
				Fail         int    `json:"fail"`
				State        int    `json:"state"`
			} `json:"wp"`
			WPTotalCount int `json:"wpTotalCount"`
		}
		if err := c.WP(http.MethodGet, "/reports/multi",
			url.Values{"source": {"1"}, "page": {"1"}, "count": {"5"}}, nil, &multi); err != nil {
			return err
		}
		fmt.Printf("\nSon WhatsApp gönderimleri (toplam %d):\n", multi.WPTotalCount)
		for _, w := range multi.WP {
			status := wpState(w.State)
			if w.State == 1 {
				status = "tamamlandı"
			}
			fmt.Printf("  %s | %s | %d numara, %d başarılı, %d başarısız | %s\n", w.ReportID, w.CampaignName, w.TotalCount, w.Success, w.Fail, status)
		}

		wpReportID := ""
		if len(os.Args) > 2 {
			wpReportID = os.Args[2]
		} else if len(multi.WP) > 0 {
			wpReportID = multi.WP[0].ReportID
		}
		if wpReportID != "" {
			var rows struct {
				WP []struct {
					Phone       string `json:"phone"`
					CountryCode string `json:"country_code"`
					State       int    `json:"state"`
					IsRead      bool   `json:"is_read"`
				} `json:"wp"`
			}
			if err := c.WP(http.MethodGet, "/reports",
				url.Values{"source": {"1"}, "report_id": {wpReportID}, "page": {"1"}, "count": {"100"}}, nil, &rows); err != nil {
				return err
			}
			fmt.Printf("\nWhatsApp %s numara bazında sonuç:\n", wpReportID)
			for _, r := range rows.WP {
				read := ""
				if r.IsRead {
					read = " (okundu)"
				}
				fmt.Printf("  +%s%s: %s%s\n", r.CountryCode, r.Phone, wpState(r.State), read)
			}
		}
		return nil
	})
}
