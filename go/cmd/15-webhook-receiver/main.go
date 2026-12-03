// 15 - Webhook alıcısı: VatanSMS'ten gelen olayları kendi sunucunuzda alın
//
//	POST /webhooks/channel : WhatsApp Business, Web Chat ve Instagram olayları
//	                         Doğrulama: X-Webhook-Secret header'ı, webhook'u kaydederken verdiğiniz secret ile aynı olmalı.
//	POST /webhooks/flow    : Flow API kanalı bot yanıtları (senaryo 14)
//	                         Doğrulama: X-Signature = "sha256=" + hex(HMAC-SHA256(secret, X-Timestamp + "." + ham gövde))
//
// Kurallar: adres herkese açık https olmalı; 2xx dönmeyen ya da geç yanıt veren (WhatsApp Business / Web Chat /
// Instagram 10 sn, Flow 5 sn) çağrılar tekrar denenmez. Olayı hızlıca kuyruğa alıp hemen 200 dönün.
// Yerelde denemek için adresinizi bir tünel servisiyle (ör. cloudflared, ngrok) dışarı açın.
// Webhook kaydı ve olay biçimleri: docs/webhooks.md
//
// Çalıştırma: go run ./cmd/15-webhook-receiver
package main

import (
	"encoding/json"
	"fmt"
	"io"
	"log"
	"net/http"
	"os"
	"strings"
	"time"

	"github.com/vayztr/vatansmsnet-samples/go/vatansms"
)

const maxSkew = 5 * time.Minute // Flow imzasında kabul edilen en fazla saat farkı

type channelEvent struct {
	EventType string         `json:"event_type"`
	Data      map[string]any `json:"data"`
}

type flowEvent struct {
	Type      string `json:"type"` // text | media | buttons | list | handoff
	ContactID string `json:"contact_id"`
	Text      string `json:"text"`
	Media     *struct {
		MediaType string `json:"media_type"`
		URL       string `json:"url"`
	} `json:"media"`
	Buttons *struct {
		Body    string `json:"body"`
		Buttons []struct {
			ID    string `json:"id"`
			Title string `json:"title"`
		} `json:"buttons"`
	} `json:"buttons"`
	List *struct {
		Body string `json:"body"`
	} `json:"list"`
}

func handleChannel(e channelEvent) {
	d := e.Data
	switch e.EventType {
	case "message.received": // WhatsApp Business
		text := fmt.Sprint(d["message_type"])
		if p, ok := d["message_payload"].(map[string]any); ok {
			if t, ok := p["text_message"].(map[string]any); ok {
				text = fmt.Sprint(t["message"])
			}
		}
		log.Printf("[WA Business] %v yazdı: %s", d["from"], text)
	case "message.status": // WhatsApp Business serbest mesaj durumu (senaryo 11)
		log.Printf("[WA Business] %v -> %v (hata kodu: %v)", d["message_id"], d["status"], d["error_code"])
	case "campaign.progress": // WhatsApp Business kampanya mesajı durumu (senaryo 10)
		reports, _ := d["completed_reports"].([]any)
		for _, r := range reports {
			rm, _ := r.(map[string]any)
			log.Printf("[WA Business] kampanya %v: %v -> %v", d["campaign_id"], rm["to"], rm["status"])
		}
	case "webchat.message.received":
		log.Printf("[Web Chat] sohbet #%v %v: %v", d["chat_id"], d["visitor_name"], d["text"])
	case "instagram.message.received":
		log.Printf("[Instagram] %v: %v", d["igsid"], d["text"])
	default:
		b, _ := json.Marshal(d)
		log.Printf("[%s] %s", e.EventType, b)
	}
}

func handleFlow(e flowEvent) {
	switch e.Type {
	case "text":
		log.Printf("[Flow] %s <- %s", e.ContactID, e.Text)
	case "buttons":
		titles := make([]string, 0, len(e.Buttons.Buttons))
		for _, b := range e.Buttons.Buttons {
			titles = append(titles, b.Title)
		}
		log.Printf("[Flow] %s <- %s [%s]", e.ContactID, e.Buttons.Body, strings.Join(titles, " | "))
	case "list":
		log.Printf("[Flow] %s <- %s (liste)", e.ContactID, e.List.Body)
	case "media":
		log.Printf("[Flow] %s <- %s: %s", e.ContactID, e.Media.MediaType, e.Media.URL)
	case "handoff":
		log.Printf("[Flow] %s: bot konuşmayı temsilciye devretti", e.ContactID)
	}
}

func main() {
	vatansms.LoadEnv()
	channelSecret := vatansms.MustEnv("WEBHOOK_SECRET")
	flowSecret := vatansms.MustEnv("FLOW_CALLBACK_SECRET")
	port := os.Getenv("WEBHOOK_PORT")
	if port == "" {
		port = "3000"
	}

	http.HandleFunc("POST /webhooks/channel", func(w http.ResponseWriter, r *http.Request) {
		if !vatansms.VerifyChannelSecret(r.Header.Get("X-Webhook-Secret"), channelSecret) {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		var e channelEvent
		err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&e)
		w.WriteHeader(http.StatusOK) // önce yanıt verin, işleme sonra
		if err == nil {
			go handleChannel(e)
		}
	})

	http.HandleFunc("POST /webhooks/flow", func(w http.ResponseWriter, r *http.Request) {
		raw, err := io.ReadAll(io.LimitReader(r.Body, 1<<20))
		if err != nil || !vatansms.VerifyFlowSignature(r.Header.Get("X-Timestamp"), r.Header.Get("X-Signature"), raw, flowSecret, time.Now(), maxSkew) {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		w.WriteHeader(http.StatusOK)
		var e flowEvent
		if json.Unmarshal(raw, &e) == nil {
			go handleFlow(e)
		}
	})

	log.Printf("Webhook alıcısı dinliyor: http://localhost:%s/webhooks/channel ve /webhooks/flow", port)
	log.Fatal(http.ListenAndServe(":"+port, nil))
}
