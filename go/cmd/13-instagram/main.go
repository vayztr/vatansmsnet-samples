// 13 - Instagram DM: hesaplar, sohbetler, mesajlar ve yanıt
//
//	GET  /api/v1/instagram/accounts                                -> bağlı Instagram hesapları
//	GET  /api/v1/instagram/chats?instagram_account_id=             -> sohbetler (cursor ile sayfalı)
//	GET  /api/v1/instagram/messages?instagram_account_id=&igsid=   -> bir sohbetin mesajları
//	POST /api/v1/instagram/message/send                            -> yanıt (metin veya tek medya)
//
// Ön koşul: hesabınızda aktif Instagram lisansı.
// Instagram kuralı: kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz;
// pencere kapalıysa 403 MESSAGING_WINDOW_CLOSED döner. Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: go run ./cmd/13-instagram
package main

import (
	"fmt"
	"net/http"
	"net/url"
	"strconv"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const sendReply = false // true yaparsanız en son sohbete örnek yanıt gönderilir

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()

		// 1) Hesaplar
		var accounts struct {
			Data []struct {
				ID           uint   `json:"id"`
				Username     string `json:"username"`
				TokenExpired bool   `json:"token_expired"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/api/v1/instagram/accounts", nil, nil, &accounts); err != nil {
			return err
		}
		if len(accounts.Data) == 0 {
			fmt.Println("Bağlı Instagram hesabı yok.")
			return nil
		}
		for _, a := range accounts.Data {
			note := ""
			if a.TokenExpired {
				note = " (yeniden bağlanmalı)"
			}
			fmt.Printf("Hesap #%d @%s%s\n", a.ID, a.Username, note)
		}
		accountID := strconv.FormatUint(uint64(accounts.Data[0].ID), 10)

		// 2) Sohbetler
		var chats struct {
			Data struct {
				Chats []struct {
					IGSID       string `json:"igsid"`
					Username    string `json:"username"`
					UnreadCount int    `json:"unread_count"`
				} `json:"chats"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/api/v1/instagram/chats",
			url.Values{"instagram_account_id": {accountID}, "count": {"20"}}, nil, &chats); err != nil {
			return err
		}
		if len(chats.Data.Chats) == 0 {
			fmt.Println("Sohbet yok.")
			return nil
		}
		for _, ch := range chats.Data.Chats {
			fmt.Printf("  @%s | okunmamış: %d\n", firstNonEmpty(ch.Username, ch.IGSID), ch.UnreadCount)
		}

		// 3) İlk sohbetin mesajları (en yeni önce). Kişi, igsid ile tanımlanır.
		chat := chats.Data.Chats[0]
		var msgs struct {
			Data struct {
				Messages []struct {
					SentByUs    bool   `json:"sent_by_us"`
					MessageType int    `json:"message_type"`
					Text        string `json:"text"`
				} `json:"messages"`
			} `json:"data"`
		}
		if err := c.WP(http.MethodGet, "/api/v1/instagram/messages",
			url.Values{"instagram_account_id": {accountID}, "igsid": {chat.IGSID}, "count": {"20"}}, nil, &msgs); err != nil {
			return err
		}
		fmt.Printf("\n@%s ile mesajlar:\n", firstNonEmpty(chat.Username, chat.IGSID))
		for i := len(msgs.Data.Messages) - 1; i >= 0; i-- {
			m := msgs.Data.Messages[i]
			who, text := "Kişi", m.Text
			if m.SentByUs {
				who = "Siz"
			}
			if text == "" {
				text = fmt.Sprintf("(medya, tip %d)", m.MessageType)
			}
			fmt.Printf("%s: %s\n", who, text)
		}

		// 4) Yanıt gönder (metin). Medya için text yerine: "media_type": "image", "media_url": "https://..."
		if sendReply {
			var sent map[string]any
			if err := c.WP(http.MethodPost, "/api/v1/instagram/message/send", nil, map[string]any{
				"instagram_account_id": accounts.Data[0].ID,
				"to":                   chat.IGSID,
				"text":                 "Merhaba, mesajınız için teşekkürler!",
			}, &sent); err != nil {
				return err
			}
			vatansms.PrintJSON("Gönderildi", sent["data"])
		}
		return nil
	})
}

func firstNonEmpty(a, b string) string {
	if a != "" {
		return a
	}
	return b
}
