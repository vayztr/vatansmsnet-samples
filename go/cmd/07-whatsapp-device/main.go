// 07 - WhatsApp cihaz bağlama ve kontrol (kendi paneli olan firmalar için)
//
//	connect: POST /wp/login/code        -> eşleştirme kodu ve regId alır
//	         POST /wp/device/check      -> bağlantı tamamlanana kadar sorgular
//	list   : GET  /wp/device            -> bağlı cihazları listeler
//	remove : DELETE /wp/delete/:reg_id  -> cihazı hesaptan kaldırır
//
// Önemli:
//   - Bağlantı, /wp/device/check yanıtında "is_connect": true görüldüğünde tamamlanır ve cihaz hesaba o anda
//     kaydedilir. Kod girildikten sonra bu ucu mutlaka çağırın; çağrılmazsa cihaz listede görünmez.
//   - DELETE /wp/delete/:reg_id cihazı hesabınızdan kaldırır, telefondaki WhatsApp bağlantısını kapatmaz.
//     Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.
//   - Gelen mesajları almak (senaryo 04) için hesapta Gelen Mesajlar paketi cihaz BAĞLANMADAN ÖNCE aktif olmalıdır.
//   - Hesabın cihaz hakkı doluysa: "maksimum cihaz sayısına ulaşıldı, ..." hatası döner.
//
// Çalıştırma:
//
//	go run ./cmd/07-whatsapp-device connect 05551234567   # telefonu bağlar
//	go run ./cmd/07-whatsapp-device list
//	go run ./cmd/07-whatsapp-device remove <reg_id>
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"os"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const (
	pollInterval = 5 * time.Second
	maxWait      = 3 * time.Minute
	usage        = "Kullanım: go run ./cmd/07-whatsapp-device connect <telefon> | list | remove <reg_id>"
)

func connect(c *vatansms.Client, phoneArg string) error {
	phone, err := vatansms.NormalizePhone(phoneArg) // ülke kodu zorunlu: +905551234567
	if err != nil {
		return err
	}

	// 1) Eşleştirme kodu al
	var login struct {
		Data struct {
			Code  string `json:"code"`
			RegID string `json:"regId"` // dikkat: bu uçta alan adı "regId"
		} `json:"data"`
	}
	if err := c.WP(http.MethodPost, "/wp/login/code", nil, map[string]string{"phone": phone}, &login); err != nil {
		return err
	}
	fmt.Printf("\nEşleştirme kodu: %s\n", login.Data.Code)
	fmt.Println(`Telefonda: WhatsApp > Bağlı cihazlar > Cihaz bağla > "Bunun yerine telefon numarasıyla bağla"`)
	fmt.Println("adımlarını izleyip bu kodu girin. Bağlantı bekleniyor...")

	// 2) Bağlantı tamamlanana kadar sorgula
	deadline := time.Now().Add(maxWait)
	for time.Now().Before(deadline) {
		time.Sleep(pollInterval)
		var check struct {
			Data struct {
				IsConnect bool `json:"is_connect"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodPost, "/wp/device/check", nil,
			map[string]string{"reg_id": login.Data.RegID, "phone": phone}, &check); err != nil {
			return err
		}
		if check.Data.IsConnect {
			fmt.Printf("\nBağlandı. reg_id: %s\n", login.Data.RegID)
			fmt.Println("Bu değeri gönderimlerde kullanmak için .env dosyasına VATANSMS_REG_ID olarak yazın.")
			return nil
		}
	}
	fmt.Println("\nSüre doldu, bağlantı tamamlanmadı. Yeni kod almak için komutu tekrar çalıştırın.")
	return nil
}

func list(c *vatansms.Client) error {
	var res struct {
		Data []struct {
			RegistrationID string `json:"registration_id"`
			DeviceNumber   string `json:"device_number"`
			PushName       string `json:"push_name"`
			LogoutDate     string `json:"logout_date"`
		} `json:"data"`
	}
	if err := c.WP(http.MethodGet, "/wp/device", nil, nil, &res); err != nil {
		return err
	}
	if len(res.Data) == 0 {
		fmt.Println("Bağlı cihaz yok.")
	}
	for _, d := range res.Data {
		status, name := "bağlı", d.PushName
		if d.LogoutDate != "" {
			status = fmt.Sprintf("bağlantı kopmuş (%s)", d.LogoutDate)
		}
		if name == "" {
			name = "-"
		}
		fmt.Printf("reg_id: %s  numara: %s  ad: %s  durum: %s\n", d.RegistrationID, d.DeviceNumber, name, status)
	}
	return nil
}

func remove(c *vatansms.Client, regID string) error {
	var res map[string]any
	if err := c.WP(http.MethodDelete, "/wp/delete/"+url.PathEscape(regID), nil, nil, &res); err != nil {
		return err
	}
	vatansms.PrintJSON("Yanıt", res) // { "data": { "message": "Cihaz başarıyla silindi", "is_deleted": true } }
	fmt.Println("\nCihaz hesaptan kaldırıldı. Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.")
	return nil
}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()
		args := os.Args[1:]
		switch {
		case len(args) == 2 && args[0] == "connect":
			return connect(c, args[1])
		case len(args) == 1 && args[0] == "list":
			return list(c)
		case len(args) == 2 && args[0] == "remove":
			return remove(c, args[1])
		default:
			fmt.Println(usage)
			return nil
		}
	})
}
