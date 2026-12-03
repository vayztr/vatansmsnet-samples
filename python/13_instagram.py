"""13 - Instagram DM: hesaplar, sohbetler, mesajlar ve yanıt

  GET  /api/v1/instagram/accounts                                -> bağlı Instagram hesapları
  GET  /api/v1/instagram/chats?instagram_account_id=             -> sohbetler (cursor ile sayfalı)
  GET  /api/v1/instagram/messages?instagram_account_id=&igsid=   -> bir sohbetin mesajları
  POST /api/v1/instagram/message/send                            -> yanıt (metin veya tek medya)

Ön koşul: hesabınızda aktif Instagram lisansı.
Instagram kuralı: kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz;
pencere kapalıysa 403 MESSAGING_WINDOW_CLOSED döner. Ayrıntılar: docs/webchat-instagram.md

Çalıştırma: python 13_instagram.py
"""
from vatansms_client import print_json, run, wp_request

SEND_REPLY = False  # True yaparsanız en son sohbete örnek yanıt gönderilir


def main() -> None:
    # 1) Hesaplar
    accounts = wp_request("GET", "/api/v1/instagram/accounts")["data"]
    if not accounts:
        print("Bağlı Instagram hesabı yok.")
        return
    for a in accounts:
        print(f"Hesap #{a['id']} @{a['username']}{' (yeniden bağlanmalı)' if a['token_expired'] else ''}")
    account = accounts[0]

    # 2) Sohbetler
    chats = wp_request("GET", "/api/v1/instagram/chats",
                       params={"instagram_account_id": account["id"], "count": 20})["data"]["chats"]
    if not chats:
        print("Sohbet yok.")
        return
    for c in chats:
        print(f"  @{c['username'] or c['igsid']} | okunmamış: {c['unread_count']}")

    # 3) İlk sohbetin mesajları (en yeni önce). Kişi, igsid ile tanımlanır.
    chat = chats[0]
    messages = wp_request("GET", "/api/v1/instagram/messages", params={
        "instagram_account_id": account["id"], "igsid": chat["igsid"], "count": 20,
    })["data"]["messages"]
    print(f"\n@{chat['username'] or chat['igsid']} ile mesajlar:")
    for m in reversed(messages):
        who = "Siz" if m["sent_by_us"] else "Kişi"
        text = m["text"] or f"(medya, tip {m['message_type']})"
        print(f"{who}: {text}")

    # 4) Yanıt gönder (metin). Medya için text yerine: "media_type": "image", "media_url": "https://..."
    if SEND_REPLY:
        sent = wp_request("POST", "/api/v1/instagram/message/send", json={
            "instagram_account_id": account["id"], "to": chat["igsid"], "text": "Merhaba, mesajınız için teşekkürler!",
        })
        print_json("Gönderildi", sent["data"])


if __name__ == "__main__":
    run(main)
