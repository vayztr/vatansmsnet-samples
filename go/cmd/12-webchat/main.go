// 12 - Web Chat: sitenizdeki sohbet penceresinden gelen mesajlar ve yanıt
//
//	GET  /api/v1/webchat/chats                -> sohbetler (en yeni önce, cursor ile sayfalı)
//	GET  /api/v1/webchat/chats/:id/messages   -> bir sohbetin mesajları
//	POST /api/v1/webchat/message/send         -> ziyaretçiye yanıt (yalnızca metin)
//
// Ön koşul: hesabınızda aktif Web Chat lisansı. Yeni mesajları anında almak için webhook kullanın (senaryo 15).
// Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: go run ./cmd/12-webchat
package main

import (
	"fmt"
	"net/http"
	"net/url"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const sendReply = false // true yaparsanız en son sohbete örnek yanıt gönderilir

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// 1) Sohbetler. count en fazla 100; sonraki sayfa için yanıttaki next_cursor'u cursor olarak gönderin.
		var chats struct {
			Data struct {
				Chats []struct {
					ID           uint   `json:"id"`
					VisitorName  string `json:"visitor_name"`
					VisitorEmail string `json:"visitor_email"`
					VisitorPhone string `json:"visitor_phone"`
					UnreadCount  int    `json:"unread_count"`
				} `json:"chats"`
				NextCursor *uint `json:"next_cursor"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/api/v1/webchat/chats", url.Values{"count": {"20"}}, nil, &chats); err != nil {
			return err
		}
		if len(chats.Data.Chats) == 0 {
			fmt.Println("Sohbet yok.")
			return nil
		}
		for _, ch := range chats.Data.Chats {
			who := ch.VisitorName
			if who == "" {
				who = ch.VisitorEmail
			}
			if who == "" {
				who = ch.VisitorPhone
			}
			fmt.Printf("#%d %s | okunmamış: %d\n", ch.ID, who, ch.UnreadCount)
		}

		// 2) İlk sohbetin mesajları (en yeni önce)
		chatID := chats.Data.Chats[0].ID
		var msgs struct {
			Data struct {
				Messages []struct {
					Author    string `json:"author"` // visitor | bot | agent
					Text      string `json:"text"`
					CreatedAt string `json:"created_at"`
				} `json:"messages"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, fmt.Sprintf("/api/v1/webchat/chats/%d/messages", chatID), url.Values{"count": {"20"}}, nil, &msgs); err != nil {
			return err
		}
		fmt.Printf("\nSohbet #%d:\n", chatID)
		for i := len(msgs.Data.Messages) - 1; i >= 0; i-- {
			m := msgs.Data.Messages[i]
			fmt.Printf("[%s] %s: %s\n", m.CreatedAt, m.Author, m.Text)
		}

		// 3) Yanıt gönder. API'den gönderilen yanıt sohbet botunu duraklatmaz.
		if sendReply {
			var sent map[string]any
			if err := c.WP(http.MethodPost, "/api/v1/webchat/message/send", nil,
				map[string]any{"chat_id": chatID, "text": "Merhaba, size nasıl yardımcı olabilirim?"}, &sent); err != nil {
				return err
			}
			vatansms.PrintJSON("Gönderildi", sent["data"])
		}
		return nil
	})
}
