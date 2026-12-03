// 09 - Alt kullanıcı yönetimi (bayi, şube, departman hesapları)
//
//	POST   /api/v1/senders -> ana hesabın başlıkları (alt kullanıcıya verilecek başlık id'leri)
//	POST   /subuser        -> alt kullanıcı oluşturur (yanıt id döndürmez)
//	GET    /subuser        -> alt kullanıcıları listeler (yeni oluşturulanın id'si buradan bulunur)
//	GET    /subuser/:id    -> tek alt kullanıcı
//	PUT    /subuser/:id    -> günceller
//	DELETE /subuser/:id    -> siler; alt kullanıcıda kalan kredi ana hesaba iade edilir
//
// Önemli (ayrıntılar: docs/subusers.md):
//   - Tüm alanlar JSON gövdede gönderilir (query string kullanılmaz).
//   - sms_credit_limit / wp_credit_limit: ana hesabınızdan DÜŞÜLÜP alt kullanıcıya aktarılır.
//   - senders: ANA hesabın başlık id'leri (/api/v1/senders yanıtındaki "id").
//   - PUT tam güncellemedir: name, surname, username, phone, email her seferinde gönderilir;
//     senders listesi alt kullanıcının başlıklarını TAMAMEN değiştirir (boş liste = tüm başlıkları kaldırır).
//   - Yeni alt kullanıcının panel yetkileri kapalı başlar; yetkileri panelden verin.
//
// Bu örnek hesabınızda bir deneme alt kullanıcısı oluşturur ve sonunda siler.
//
// Çalıştırma: go run ./cmd/09-subusers
package main

import (
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	"net/http"
	"strconv"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const (
	smsCreditLimit = 0 // alt kullanıcıya aktarılacak SMS kredisi (ana hesaptan düşülür)
	wpCreditLimit  = 0 // alt kullanıcıya aktarılacak WhatsApp kredisi (ana hesaptan düşülür)
)

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// 1) Alt kullanıcıya verilecek başlığın id'sini bul (ana hesabın başlıkları)
		var senders struct {
			Data []struct {
				ID     int64  `json:"id"`
				Sender string `json:"sender"`
			} `json:"data"`
		}
		if err := c.SMSPost("/api/v1/senders", nil, &senders); err != nil {
			return err
		}
		senderName := vatansms.MustEnv("VATANSMS_SENDER")
		var senderID int64
		for _, s := range senders.Data {
			if s.Sender == senderName {
				senderID = s.ID
			}
		}
		if senderID == 0 {
			return fmt.Errorf("%q başlığı bulunamadı", senderName)
		}

		// 2) Oluştur. Kullanıcı adı, telefon ve e-posta sistem genelinde benzersiz olmalıdır.
		ms := strconv.FormatInt(time.Now().UnixMilli(), 10)
		suffix := ms[len(ms)-7:]
		secret := make([]byte, 4)
		if _, err := rand.Read(secret); err != nil {
			return err
		}
		username := "sube_" + suffix
		phone := "+90500" + suffix // ülke koduyla
		email := "sube_" + suffix + "@example.com"

		var created struct {
			Data string `json:"data"`
		}
		if err := c.WP(http.MethodPost, "/subuser", nil, map[string]any{
			"name":             "Kadıköy",
			"surname":          "Şubesi",
			"username":         username,
			"password":         hex.EncodeToString(secret) + "!7a", // alt kullanıcının panel giriş şifresi
			"phone":            phone,
			"email":            email,
			"sms_credit_limit": smsCreditLimit,
			"wp_credit_limit":  wpCreditLimit,
			"senders":          []int64{senderID},
		}, &created); err != nil {
			return err
		}
		fmt.Printf("Oluşturma: %s\n", created.Data) // "işlem başarılı"

		// 3) Yanıt id döndürmediği için listeden kullanıcı adıyla bul
		var list struct {
			Data []struct {
				ID       int64  `json:"id"`
				Username string `json:"username"`
			} `json:"data"` // alt kullanıcı yoksa null döner
		}
		if err := c.WP(http.MethodGet, "/subuser", nil, nil, &list); err != nil {
			return err
		}
		var id int64
		for _, u := range list.Data {
			if u.Username == username {
				id = u.ID
			}
		}
		if id == 0 {
			return errors.New("oluşturulan alt kullanıcı listede bulunamadı")
		}
		fmt.Printf("\nToplam %d alt kullanıcı. Yeni alt kullanıcının id'si: %d\n", len(list.Data), id)

		// 4) Tek alt kullanıcıyı getir
		var detail map[string]any
		if err := c.WP(http.MethodGet, fmt.Sprintf("/subuser/%d", id), nil, nil, &detail); err != nil {
			return err
		}
		vatansms.PrintJSON("Alt kullanıcı", detail["data"]) // sms_credit, wp_credit, sendername

		// 5) Güncelle: tüm alanları gönderin; senders'a korunacak başlıkların hepsini (ana hesap id'leri) yazın
		var updated struct {
			Data struct {
				Surname string `json:"surname"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodPut, fmt.Sprintf("/subuser/%d", id), nil, map[string]any{
			"name":     "Kadıköy",
			"surname":  "Merkez Şubesi",
			"username": username,
			"phone":    phone,
			"email":    email,
			"senders":  []int64{senderID},
		}, &updated); err != nil {
			return err
		}
		fmt.Printf("\nGüncellendi: %s\n", updated.Data.Surname)

		// 6) Sil: alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir
		var removed struct {
			Data string `json:"data"`
		}
		if err := c.WP(http.MethodDelete, fmt.Sprintf("/subuser/%d", id), nil, nil, &removed); err != nil {
			return err
		}
		fmt.Printf("\n%s\n", removed.Data)
		return nil
	})
}
