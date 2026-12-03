"""15 - Webhook alıcısı: VatanSMS'ten gelen olayları kendi sunucunuzda alın

  POST /webhooks/channel : WhatsApp Business, Web Chat ve Instagram olayları
                           Doğrulama: X-Webhook-Secret header'ı, webhook'u kaydederken verdiğiniz secret ile aynı olmalı.
  POST /webhooks/flow    : Flow API kanalı bot yanıtları (senaryo 14)
                           Doğrulama: X-Signature = "sha256=" + hex(HMAC-SHA256(secret, X-Timestamp + "." + ham gövde))

Kurallar: adres herkese açık https olmalı; 2xx dönmeyen ya da geç yanıt veren (WhatsApp Business / Web Chat /
Instagram 10 sn, Flow 5 sn) çağrılar tekrar denenmez. Olayı hızlıca kuyruğa alıp hemen 200 dönün.
Yerelde denemek için adresinizi bir tünel servisiyle (ör. cloudflared, ngrok) dışarı açın.
Webhook kaydı ve olay biçimleri: docs/webhooks.md

Bu örnek Python'un yerleşik sunucusunu kullanır; üretimde Flask/FastAPI/Django gibi bir çatıda aynı doğrulamayı yapın.

Çalıştırma: python 15_webhook_receiver.py
"""
import hashlib
import hmac
import json
import os
import time
from http.server import BaseHTTPRequestHandler, HTTPServer

from vatansms_client import env

PORT = int(os.environ.get("WEBHOOK_PORT", "3000"))
MAX_SKEW_SECONDS = 300  # Flow imzasında kabul edilen en fazla saat farkı


def verify_channel(headers) -> bool:
    return hmac.compare_digest(headers.get("X-Webhook-Secret", ""), env("WEBHOOK_SECRET"))


def verify_flow(headers, raw_body: bytes) -> bool:
    timestamp = headers.get("X-Timestamp", "")
    try:
        if abs(time.time() - int(timestamp)) > MAX_SKEW_SECONDS:
            return False
    except ValueError:
        return False
    digest = hmac.new(env("FLOW_CALLBACK_SECRET").encode(), f"{timestamp}.".encode() + raw_body, hashlib.sha256)
    return hmac.compare_digest(headers.get("X-Signature", ""), "sha256=" + digest.hexdigest())


def handle_channel_event(event: dict) -> None:
    d = event.get("data") or {}
    kind = event.get("event_type")
    if kind == "message.received":  # WhatsApp Business
        text = ((d.get("message_payload") or {}).get("text_message") or {}).get("message")
        text = text or f"(tip {d.get('message_type')})"
        print(f"[WA Business] {d.get('from')} yazdı: {text}")
    elif kind == "message.status":  # WhatsApp Business serbest mesaj durumu (senaryo 11)
        error = f" (hata {d['error_code']})" if d.get("error_code") else ""
        print(f"[WA Business] {d.get('message_id')} -> {d.get('status')}{error}")
    elif kind == "campaign.progress":  # WhatsApp Business kampanya mesajı durumu (senaryo 10)
        for r in d.get("completed_reports") or []:
            print(f"[WA Business] kampanya {d.get('campaign_id')}: {r.get('to')} -> {r.get('status')}")
    elif kind == "webchat.message.received":
        print(f"[Web Chat] sohbet #{d.get('chat_id')} {d.get('visitor_name') or d.get('visitor_email')}: {d.get('text')}")
    elif kind == "instagram.message.received":
        print(f"[Instagram] {d.get('igsid')}: {d.get('text') or '(medya)'}")
    else:
        print(f"[{kind}] {json.dumps(d, ensure_ascii=False)}")


def handle_flow_event(event: dict) -> None:
    # type: text | media | buttons | list | handoff
    kind, contact = event.get("type"), event.get("contact_id")
    if kind == "text":
        print(f"[Flow] {contact} <- {event.get('text')}")
    elif kind == "buttons":
        titles = " | ".join(b["title"] for b in event["buttons"]["buttons"])
        print(f"[Flow] {contact} <- {event['buttons']['body']} [{titles}]")
    elif kind == "list":
        print(f"[Flow] {contact} <- {event['list']['body']} (liste)")
    elif kind == "media":
        print(f"[Flow] {contact} <- {event['media']['media_type']}: {event['media']['url']}")
    elif kind == "handoff":
        print(f"[Flow] {contact}: bot konuşmayı temsilciye devretti")


class Handler(BaseHTTPRequestHandler):
    def do_POST(self) -> None:
        raw = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        if self.path == "/webhooks/channel":
            ok, handler = verify_channel(self.headers), handle_channel_event
        elif self.path == "/webhooks/flow":
            ok, handler = verify_flow(self.headers, raw), handle_flow_event
        else:
            self.send_response(404)
            self.end_headers()
            return
        self.send_response(200 if ok else 401)  # önce yanıt verin, işleme sonra
        self.end_headers()
        if ok:
            self.wfile.write(b"ok")
            try:
                handler(json.loads(raw))
            except (ValueError, KeyError) as err:
                print(f"Olay işlenemedi: {err}")

    def log_message(self, *args) -> None:  # varsayılan erişim logunu kapat
        pass


if __name__ == "__main__":
    print(f"Webhook alıcısı dinliyor: http://localhost:{PORT}/webhooks/channel ve /webhooks/flow")
    HTTPServer(("", PORT), Handler).serve_forever()
