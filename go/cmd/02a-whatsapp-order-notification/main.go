// 02a - Sipariş / kargo bildirimi (WhatsApp, kişiye özel mesaj)
// Her alıcıya farklı içerik gönderir: POST /bulk/wp/nton
// Önizleme adımı yoktur, istek kabul edildiği anda gönderim başlar.
//
// Çalıştırma: go run ./cmd/02a-whatsapp-order-notification
package main

import (
	"fmt"
	"net/http"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

type order struct {
	Phone, Name, OrderNo, Cargo, Tracking string
}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()
		regID := vatansms.MustEnv("VATANSMS_REG_ID")

		// Kendi sisteminizden gelen siparişler (örnek veri)
		orders := []order{
			{vatansms.MustEnv("TEST_PHONE"), "Ayşe", "SP-10023", "Yurtiçi Kargo", "7300123456"},
		}

		messages := []map[string]string{}
		for _, o := range orders {
			target, err := vatansms.NormalizePhone(o.Phone) // +905551234567
			if err != nil {
				return err
			}
			messages = append(messages, map[string]string{
				"reg_id": regID,
				"target": target,
				"message": fmt.Sprintf("Merhaba %s, %s numaralı siparişiniz kargoya verildi.\nKargo: %s\nTakip no: %s",
					o.Name, o.OrderNo, o.Cargo, o.Tracking),
			})
		}

		var res struct {
			Reports []struct {
				ReportID string `json:"reportId"`
				Phone    string `json:"phone"`
			} `json:"reports"`
		}
		err := c.WP(http.MethodPost, "/bulk/wp/nton", nil, map[string]any{
			// "send_date": "2026-12-17T13:15:00+03:00", // ileri tarihli gönderim için (saat dilimi zorunlu)
			"messages": messages,
		}, &res)
		if err != nil {
			return err
		}

		vatansms.PrintJSON("Yanıt", res)
		// Her mesaj için ayrı bir reportId döner. Teslimat durumunu sorgulamak için saklayın.
		for _, r := range res.Reports {
			fmt.Printf("%s -> reportId: %s\n", r.Phone, r.ReportID)
		}
		return nil
	})
}
