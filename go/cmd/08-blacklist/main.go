// 08 - Kara liste yönetimi (SMS)
// İYS çıkışlarını ve "beni listeden çıkarın" taleplerini kara listeye işler.
// Kara listedeki numaralara gönderim yapılmaz; gönderim yanıtında bu numaralar sayılmaz.
//  1. POST /api/v1/add/blacklist     -> numara ekler (tek numara)
//  2. POST /api/v1/blacklists        -> listeyi getirir (en fazla 10.000 kayıt)
//  3. POST /api/v1/delete/blacklist  -> numarayı listeden çıkarır
//
// Numara biçimi: ülke koduyla gönderin (+905551234567). "0555..." biçimi kabul edilmez.
// Kara liste API anahtarının ait olduğu kullanıcıya aittir; alt kullanıcıların listeleri ayrıdır.
//
// Çalıştırma: go run ./cmd/08-blacklist [numara]
// Varsayılan olarak uydurma bir numara (+905000000000) eklenir ve sonunda tekrar silinir.
package main

import (
	"fmt"
	"os"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		input := "+905000000000"
		if len(os.Args) > 1 {
			input = os.Args[1]
		}
		phone, err := vatansms.NormalizePhone(input) // +90XXXXXXXXXX
		if err != nil {
			return err
		}

		// 1) Ekle
		var added struct {
			Data string `json:"data"`
		}
		if err := c.SMSPost("/api/v1/add/blacklist", map[string]any{"phone": phone}, &added); err != nil {
			return err
		}
		fmt.Println(added.Data) // "Girdiğiniz telefon numarası(...) başarıyla kara listenize eklendi."
		// Numara zaten listedeyse hata döner: "bu numara ile kayıtlı kayıt zaten bulunmaktadır"

		// 2) Listele. "phone" alanı ülke kodu olmadan sayı olarak, ülke kodu ayrı alanda döner.
		var list struct {
			Data []struct {
				Phone       int64  `json:"phone"`
				CountryCode string `json:"country_code"`
				CreatedAt   string `json:"created_at"`
				AddedType   string `json:"added_type"`
			} `json:"data"`
		}
		if err := c.SMSPost("/api/v1/blacklists", nil, &list); err != nil {
			return err
		}
		fmt.Printf("\nKara listede %d numara var. Son eklenenler:\n", len(list.Data))
		start := max(0, len(list.Data)-5)
		found := false
		for i, e := range list.Data {
			full := fmt.Sprintf("+%s%d", e.CountryCode, e.Phone)
			if i >= start {
				fmt.Printf("  %s | %s | %s\n", full, e.CreatedAt, e.AddedType)
			}
			if full == phone {
				found = true
			}
		}
		fmt.Printf("%s listede: %v\n", phone, map[bool]string{true: "evet", false: "hayır"}[found])

		// 3) Sil (numara ülke koduyla, birebir eşleşmeli)
		var removed struct {
			Data string `json:"data"`
		}
		if err := c.SMSPost("/api/v1/delete/blacklist", map[string]any{"phone": phone}, &removed); err != nil {
			return err
		}
		fmt.Printf("\n%s\n", removed.Data)
		// Listede olmayan numara için hata döner: "veri/veriler bulunamadı"
		return nil
	})
}
