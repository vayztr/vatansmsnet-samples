// 14 - Flow (chatbot) API kanalı: kendi uygulamanızdaki kullanıcıları panelde kurduğunuz flow'lara bağlayın
//
//	setup <callback_url>  : PUT  /flow/api/config           -> bot yanıtlarının gönderileceği adresi kaydeder
//	send <contact> <metin>: POST /flow/api/messages         -> kullanıcının mesajını flow'a iletir
//	pause <contact>       : POST /flow/api/contacts/pause   -> botu bu kişi için susturur (temsilci devraldı)
//	resume <contact>      : POST /flow/api/contacts/resume  -> botu yeniden açar
//	status <c1,c2,...>    : GET  /flow/api/contacts/paused  -> bot bu kişiler için susturulmuş mu
//
// Nasıl çalışır: mesajı POST /flow/api/messages ile gönderirsiniz (202 döner); botun cevabı her zaman
// callback_url adresinize imzalı bir POST olarak gelir (alıcı örneği: senaryo 15).
// Ön koşul: aktif Flow paketi ve panelde yayınlanmış (active), API kanalına açık bir flow.
// Ayrıntılar: docs/flow-api.md
//
// Çalıştırma:
//
//	go run ./cmd/14-flow-api setup https://ornek.com/webhooks/flow
//	go run ./cmd/14-flow-api send kullanici-42 "Merhaba"
//	go run ./cmd/14-flow-api pause kullanici-42
//	go run ./cmd/14-flow-api resume kullanici-42
//	go run ./cmd/14-flow-api status kullanici-42,kullanici-43
package main

import (
	"crypto/rand"
	"fmt"
	"net/http"
	"net/url"
	"os"
	"strings"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const usage = "Kullanım: go run ./cmd/14-flow-api setup <callback_url> | send <contact_id> <metin> | pause|resume <contact_id> | status <id,id>"

func uuid4() string {
	b := make([]byte, 16)
	_, _ = rand.Read(b)
	b[6] = b[6]&0x0f | 0x40
	b[8] = b[8]&0x3f | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:])
}

func main() {
	vatansms.Run(func() error {
		c := vatansms.FromEnv()
		args := os.Args[1:]
		var res map[string]any

		switch {
		case len(args) == 2 && args[0] == "setup":
			// callback_url: https olmalı ve herkese açık bir adrese çıkmalı.
			if err := c.WP(http.MethodPut, "/flow/api/config", nil,
				map[string]any{"callback_url": args[1], "is_active": true}, &res); err != nil {
				return err
			}
			vatansms.PrintJSON("Ayar", res["data"])
			// secret yalnızca ilk kayıtta (veya rotate_secret: true ile) bir kez döner; kaydedin.
			if d, _ := res["data"].(map[string]any); d["secret"] != nil {
				fmt.Println("\nBu secret değerini .env dosyasına FLOW_CALLBACK_SECRET olarak yazın.")
			}

		case len(args) >= 3 && args[0] == "send":
			if err := c.WP(http.MethodPost, "/flow/api/messages", nil, map[string]any{
				"contact_id": args[1], // sizin sisteminizdeki kullanıcı kimliği (A-Z a-z 0-9 _ . @ + -)
				"text":       strings.Join(args[2:], " "),
				"message_id": uuid4(), // aynı mesajı tekrar gönderirseniz 10 dk içinde çift işlenmez
				// "selection_id": "evet",                // kullanıcı bir butona/listeye tıkladıysa seçimin id'si
				// "variables": map[string]string{"musteri_no": "1234"}, // flow içinde kullanılacak değişkenler
			}, &res); err != nil {
				return err
			}
			vatansms.PrintJSON("Yanıt", res["data"]) // {"accepted": true, "duplicate": false}
			fmt.Println("\nBotun cevabı callback_url adresinize gelecek (senaryo 15).")

		case len(args) == 2 && (args[0] == "pause" || args[0] == "resume"):
			if err := c.WP(http.MethodPost, "/flow/api/contacts/"+args[0], nil, map[string]string{"contact_id": args[1]}, &res); err != nil {
				return err
			}
			vatansms.PrintJSON("Durum", res["data"]) // {bot_paused, conversation_state, reason}

		case len(args) == 2 && args[0] == "status":
			if err := c.WP(http.MethodGet, "/flow/api/contacts/paused", url.Values{"contact_id": {args[1]}}, nil, &res); err != nil {
				return err
			}
			vatansms.PrintJSON("Bot susturulmuş mu", res["data"]) // {"kullanici-42": true, ...} (en fazla 100 kişi)

		default:
			fmt.Println(usage)
		}
		return nil
	})
}
