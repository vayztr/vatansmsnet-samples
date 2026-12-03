"""12 - Web Chat: sitenizdeki sohbet penceresinden gelen mesajlar ve yanıt

  GET  /api/v1/webchat/chats                -> sohbetler (en yeni önce, cursor ile sayfalı)
  GET  /api/v1/webchat/chats/:id/messages   -> bir sohbetin mesajları
  POST /api/v1/webchat/message/send         -> ziyaretçiye yanıt (yalnızca metin)

Ön koşul: hesabınızda aktif Web Chat lisansı. Yeni mesajları anında almak için webhook kullanın (senaryo 15).
Ayrıntılar: docs/webchat-instagram.md

Çalıştırma: python 12_webchat.py
"""
from vatansms_client import print_json, run, wp_request

SEND_REPLY = False  # True yaparsanız en son sohbete örnek yanıt gönderilir


def main() -> None:
    # 1) Sohbetler. count en fazla 100; sonraki sayfa için yanıttaki next_cursor'u cursor olarak gönderin.
    chats = wp_request("GET", "/api/v1/webchat/chats", params={"count": 20})["data"]["chats"]
    if not chats:
        print("Sohbet yok.")
        return
    for c in chats:
        who = c["visitor_name"] or c["visitor_email"] or c["visitor_phone"]
        print(f"#{c['id']} {who} | okunmamış: {c['unread_count']}")

    # 2) İlk sohbetin mesajları (en yeni önce)
    chat = chats[0]
    messages = wp_request("GET", f"/api/v1/webchat/chats/{chat['id']}/messages", params={"count": 20})["data"]["messages"]
    print(f"\nSohbet #{chat['id']}:")
    for m in reversed(messages):
        print(f"[{m['created_at']}] {m['author']}: {m['text']}")  # author: visitor | bot | agent

    # 3) Yanıt gönder. API'den gönderilen yanıt sohbet botunu duraklatmaz.
    if SEND_REPLY:
        sent = wp_request("POST", "/api/v1/webchat/message/send",
                          json={"chat_id": chat["id"], "text": "Merhaba, size nasıl yardımcı olabilirim?"})
        print_json("Gönderildi", sent["data"])


if __name__ == "__main__":
    run(main)
