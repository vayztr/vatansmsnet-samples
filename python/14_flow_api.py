"""14 - Flow (chatbot) API kanalı: kendi uygulamanızdaki kullanıcıları panelde kurduğunuz flow'lara bağlayın

  setup <callback_url>  : PUT  /flow/api/config           -> bot yanıtlarının gönderileceği adresi kaydeder
  send <contact> <metin>: POST /flow/api/messages         -> kullanıcının mesajını flow'a iletir
  pause <contact>       : POST /flow/api/contacts/pause   -> botu bu kişi için susturur (temsilci devraldı)
  resume <contact>      : POST /flow/api/contacts/resume  -> botu yeniden açar
  status <c1,c2,...>    : GET  /flow/api/contacts/paused  -> bot bu kişiler için susturulmuş mu

Nasıl çalışır: mesajı POST /flow/api/messages ile gönderirsiniz (202 döner); botun cevabı her zaman
callback_url adresinize imzalı bir POST olarak gelir (alıcı örneği: senaryo 15).
Ön koşul: aktif Flow paketi ve panelde yayınlanmış (active), API kanalına açık bir flow.
Ayrıntılar: docs/flow-api.md

Çalıştırma:
  python 14_flow_api.py setup https://ornek.com/webhooks/flow
  python 14_flow_api.py send kullanici-42 "Merhaba"
  python 14_flow_api.py pause kullanici-42
  python 14_flow_api.py resume kullanici-42
  python 14_flow_api.py status kullanici-42,kullanici-43
"""
import sys
import uuid

from vatansms_client import print_json, run, wp_request

USAGE = ("Kullanım: python 14_flow_api.py setup <callback_url> | send <contact_id> <metin> | "
         "pause|resume <contact_id> | status <id,id>")


def main() -> None:
    args = sys.argv[1:]
    command = args[0] if args else ""

    if command == "setup" and len(args) == 2:
        # callback_url: https olmalı ve herkese açık bir adrese çıkmalı.
        res = wp_request("PUT", "/flow/api/config", json={"callback_url": args[1], "is_active": True})
        print_json("Ayar", res["data"])
        # secret yalnızca ilk kayıtta (veya rotate_secret: true ile) bir kez döner; kaydedin.
        if res["data"].get("secret"):
            print("\nBu secret değerini .env dosyasına FLOW_CALLBACK_SECRET olarak yazın.")
    elif command == "send" and len(args) >= 3:
        res = wp_request("POST", "/flow/api/messages", json={
            "contact_id": args[1],              # sizin sisteminizdeki kullanıcı kimliği (A-Z a-z 0-9 _ . @ + -)
            "text": " ".join(args[2:]),
            "message_id": str(uuid.uuid4()),    # aynı mesajı tekrar gönderirseniz 10 dk içinde çift işlenmez
            # "selection_id": "evet",           # kullanıcı bir butona/listeye tıkladıysa seçimin id'si
            # "variables": {"musteri_no": "1234"},  # flow içinde kullanılacak değişkenler
        })
        print_json("Yanıt", res["data"])  # {"accepted": true, "duplicate": false}
        print("\nBotun cevabı callback_url adresinize gelecek (senaryo 15).")
    elif command in ("pause", "resume") and len(args) == 2:
        res = wp_request("POST", f"/flow/api/contacts/{command}", json={"contact_id": args[1]})
        print_json("Durum", res["data"])  # {bot_paused, conversation_state, reason}
    elif command == "status" and len(args) == 2:
        res = wp_request("GET", "/flow/api/contacts/paused", params={"contact_id": args[1]})
        print_json("Bot susturulmuş mu", res["data"])  # {"kullanici-42": true, ...} (en fazla 100 kişi)
    else:
        print(USAGE)


if __name__ == "__main__":
    run(main)
