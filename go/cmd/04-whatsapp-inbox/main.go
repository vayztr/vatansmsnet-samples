// 04 - Gelen WhatsApp mesajları ve iki yönlü sohbet (CRM / destek ekranı)
//  1. GET  /whatsapp/incomingchats             -> sohbet listesi (her sohbetin son mesajı + okunmamış sayısı)
//  2. GET  /whatsapp/incomingmessages?chat=... -> bir sohbetin mesaj geçmişi
//  3. GET  /whatsapp/file/:filename            -> mesajdaki medyayı (görsel, PDF, ses...) indirir
//  4. POST /whatsapp/readchat                  -> sohbeti okundu olarak işaretler
//  5. POST /bulk/wp/nton                       -> müşteriye yanıt gönderir
//
// ÖN KOŞUL: Hesabınızda aktif "Gelen Mesajlar" paketi olmalıdır. Paket yoksa gelen mesajlar sisteme
// hiç kaydedilmez ve sohbet listesi boş döner. Paketi WhatsApp cihazınızı bağladıktan SONRA aldıysanız
// cihazı panelden çıkış yapıp yeniden bağlayın; paket bilgisi cihaza bağlantı sırasında iletilir.
//
// Sohbet alanları:
//
//	main_phone : sizin WhatsApp numaranız, "+" olmadan (ör. 905321112233)
//	with       : müşterinin numarası
//	chat       : sohbet anahtarı = main_phone + "-" + with  (mesaj geçmişi için kullanılır)
//
// Çalıştırma: go run ./cmd/04-whatsapp-inbox
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"strings"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const sendReply = false // true yaparsanız ilk okunmamış sohbete örnek yanıt gönderilir

type message struct {
	MainPhone string `json:"main_phone"`
	With      string `json:"with"`
	Chat      string `json:"chat"`
	Regid     string `json:"regid"`
	Sendby    string `json:"sendby"`
	Text      string `json:"text"`
	File      string `json:"file"`
	Time      string `json:"time"`
}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// 1) Okunmamış mesajı olan sohbetler (sayfa başına 20 sohbet, en yeni en üstte)
		var chatsRes struct {
			Data struct {
				TotalUnreadCount int `json:"total_unread_count"`
				Chats            []struct {
					message
					UnreadCount int `json:"unread_count"`
				} `json:"chats"` // sonuç yoksa null döner
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/whatsapp/incomingchats",
			url.Values{"page": {"1"}, "get_unread": {"true"}}, nil, &chatsRes); err != nil {
			return err
		}
		fmt.Printf("Toplam okunmamış mesaj: %d\n", chatsRes.Data.TotalUnreadCount)
		if len(chatsRes.Data.Chats) == 0 {
			fmt.Println("Okunmamış sohbet yok.")
			return nil
		}
		for _, ch := range chatsRes.Data.Chats {
			fmt.Printf("- %s: %d okunmamış | son mesaj: %s\n", ch.With, ch.UnreadCount, ch.Text)
		}
		chat := chatsRes.Data.Chats[0].message

		// 2) Mesaj geçmişi. direction=2: mesaj zamanına göre en yeniden eskiye. Sayfa başına 20 mesaj.
		var msgsRes struct {
			Data []message `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/whatsapp/incomingmessages",
			url.Values{"chat": {chat.Chat}, "page": {"1"}, "direction": {"2"}}, nil, &msgsRes); err != nil {
			return err
		}
		fmt.Printf("\n%s ile son mesajlar:\n", chat.With)
		for i := len(msgsRes.Data) - 1; i >= 0; i-- {
			m := msgsRes.Data[i]
			who := "Müşteri"
			if m.Sendby == m.MainPhone {
				who = "Siz"
			}
			attachment := ""
			if m.File != "" {
				attachment = "  (ek: " + m.File + ")"
			}
			fmt.Printf("[%s] %s: %s%s\n", m.Time, who, m.Text, attachment)
		}

		// 3) Medya ekleri. "file" alanındaki ad URL'de kodlanarak kullanılmalıdır (boşluk vb. içerebilir).
		for _, m := range msgsRes.Data {
			if m.File == "" {
				continue
			}
			data, contentType, err := c.Download("/whatsapp/file/" + url.PathEscape(m.File))
			if err != nil {
				return err
			}
			if err := os.MkdirAll("downloads", 0o755); err != nil {
				return err
			}
			target := filepath.Join("downloads", filepath.Base(m.File))
			if err := os.WriteFile(target, data, 0o644); err != nil {
				return err
			}
			fmt.Printf("İndirildi: %s (%s, %d bayt)\n", target, contentType, len(data))
		}

		// 4) Okundu işaretle. DİKKAT: "chat" alanına sohbet anahtarı değil, müşterinin numarası (with) gönderilir.
		//    Yanlış değer gönderilirse de 200 döner ama hiçbir mesaj işaretlenmez.
		if err := c.WP(http.MethodPost, "/whatsapp/readchat", nil,
			map[string]string{"main_phone": chat.MainPhone, "chat": chat.With}, nil); err != nil {
			return err
		}
		fmt.Println("\nSohbet okundu olarak işaretlendi.")

		// 5) Yanıt gönder (mesajın geldiği cihazdan)
		if sendReply {
			regID := chat.Regid
			if regID == "" {
				regID = vatansms.MustEnv("VATANSMS_REG_ID")
			}
			// "with" ülke koduyla gelir (yabancı numara olabilir); +90 eklemeyin, yalnızca "+" ekleyin.
			target := chat.With
			if !strings.HasPrefix(target, "+") {
				target = "+" + target
			}
			var reply struct {
				Reports []struct {
					ReportID string `json:"reportId"`
				} `json:"reports"`
			}
			if err := c.WP(http.MethodPost, "/bulk/wp/nton", nil, map[string]any{
				"messages": []map[string]string{{
					"reg_id":  regID,
					"target":  target,
					"message": "Merhaba, mesajınızı aldık. En kısa sürede dönüş yapacağız.",
				}},
			}, &reply); err != nil {
				return err
			}
			fmt.Printf("Yanıt gönderildi. reportId: %s\n", reply.Reports[0].ReportID)
		}
		return nil
	})
}
