"""04 - Gelen WhatsApp mesajları ve iki yönlü sohbet (CRM / destek ekranı)

  1) GET  /whatsapp/incomingchats             -> sohbet listesi (her sohbetin son mesajı + okunmamış sayısı)
  2) GET  /whatsapp/incomingmessages?chat=... -> bir sohbetin mesaj geçmişi
  3) GET  /whatsapp/file/:filename            -> mesajdaki medyayı (görsel, PDF, ses...) indirir
  4) POST /whatsapp/readchat                  -> sohbeti okundu olarak işaretler
  5) POST /bulk/wp/nton                       -> müşteriye yanıt gönderir

ÖN KOŞUL: Hesabınızda aktif "Gelen Mesajlar" paketi olmalıdır. Paket yoksa gelen mesajlar sisteme
hiç kaydedilmez ve sohbet listesi boş döner. Paketi WhatsApp cihazınızı bağladıktan SONRA aldıysanız
cihazı panelden çıkış yapıp yeniden bağlayın; paket bilgisi cihaza bağlantı sırasında iletilir.

Sohbet alanları:
  main_phone : sizin WhatsApp numaranız, "+" olmadan (ör. 905321112233)
  with       : müşterinin numarası
  chat       : sohbet anahtarı = main_phone + "-" + with  (mesaj geçmişi için kullanılır)

Çalıştırma: python 04_whatsapp_inbox.py
"""
from pathlib import Path
from urllib.parse import quote

from vatansms_client import env, run, wp_download, wp_request

SEND_REPLY = False  # True yaparsanız ilk okunmamış sohbete örnek yanıt gönderilir


def main() -> None:
    # 1) Okunmamış mesajı olan sohbetler (sayfa başına 20 sohbet, en yeni en üstte)
    chats_res = wp_request("GET", "/whatsapp/incomingchats", params={"page": 1, "get_unread": "true"})["data"]
    chats = chats_res.get("chats") or []  # sonuç yoksa null döner
    print(f"Toplam okunmamış mesaj: {chats_res.get('total_unread_count')}")
    if not chats:
        print("Okunmamış sohbet yok.")
        return
    for c in chats:
        print(f"- {c['with']}: {c['unread_count']} okunmamış | son mesaj: {c['text']}")

    chat = chats[0]

    # 2) Mesaj geçmişi. direction=2: mesaj zamanına göre en yeniden eskiye. Sayfa başına 20 mesaj.
    messages = wp_request("GET", "/whatsapp/incomingmessages",
                          params={"chat": chat["chat"], "page": 1, "direction": 2})["data"] or []
    print(f"\n{chat['with']} ile son mesajlar:")
    for m in reversed(messages):
        who = "Siz" if m["sendby"] == m["main_phone"] else "Müşteri"
        attachment = f"  (ek: {m['file']})" if m.get("file") else ""
        print(f"[{m['time']}] {who}: {m['text']}{attachment}")

    # 3) Medya ekleri. "file" alanındaki ad URL'de kodlanarak kullanılmalıdır (boşluk vb. içerebilir).
    for m in (x for x in messages if x.get("file")):
        content, content_type = wp_download(f"/whatsapp/file/{quote(m['file'], safe='')}")
        target = Path("downloads") / Path(m["file"]).name
        target.parent.mkdir(exist_ok=True)
        target.write_bytes(content)
        print(f"İndirildi: {target} ({content_type}, {len(content)} bayt)")

    # 4) Okundu işaretle. DİKKAT: "chat" alanına sohbet anahtarı değil, müşterinin numarası (with) gönderilir.
    #    Yanlış değer gönderilirse de 200 döner ama hiçbir mesaj işaretlenmez.
    wp_request("POST", "/whatsapp/readchat", json={"main_phone": chat["main_phone"], "chat": chat["with"]})
    print("\nSohbet okundu olarak işaretlendi.")

    # 5) Yanıt gönder (mesajın geldiği cihazdan)
    if SEND_REPLY:
        target_phone = chat["with"] if chat["with"].startswith("+") else "+" + chat["with"]
        reply = wp_request("POST", "/bulk/wp/nton", json={"messages": [{
            "reg_id": chat.get("regid") or env("VATANSMS_REG_ID"),
            # "with" ülke koduyla gelir (yabancı numara olabilir); +90 eklemeyin, yalnızca "+" ekleyin.
            "target": target_phone,
            "message": "Merhaba, mesajınızı aldık. En kısa sürede dönüş yapacağız.",
        }]})
        print(f"Yanıt gönderildi. reportId: {reply['reports'][0]['reportId']}")


if __name__ == "__main__":
    run(main)
