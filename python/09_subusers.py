"""09 - Alt kullanıcı yönetimi (bayi, şube, departman hesapları)

  POST   /api/v1/senders -> ana hesabın başlıkları (alt kullanıcıya verilecek başlık id'leri)
  POST   /subuser        -> alt kullanıcı oluşturur (yanıt id döndürmez)
  GET    /subuser        -> alt kullanıcıları listeler (yeni oluşturulanın id'si buradan bulunur)
  GET    /subuser/:id    -> tek alt kullanıcı
  PUT    /subuser/:id    -> günceller
  DELETE /subuser/:id    -> siler; alt kullanıcıda kalan kredi ana hesaba iade edilir

Önemli (ayrıntılar: docs/subusers.md):
 - Tüm alanlar JSON gövdede gönderilir (query string kullanılmaz).
 - sms_credit_limit / wp_credit_limit: ana hesabınızdan DÜŞÜLÜP alt kullanıcıya aktarılır.
 - senders: ANA hesabın başlık id'leri (/api/v1/senders yanıtındaki "id").
 - PUT tam güncellemedir: name, surname, username, phone, email her seferinde gönderilir;
   senders listesi alt kullanıcının başlıklarını TAMAMEN değiştirir (boş liste = tüm başlıkları kaldırır).
 - Yeni alt kullanıcının panel yetkileri kapalı başlar; yetkileri panelden verin.

Bu örnek hesabınızda bir deneme alt kullanıcısı oluşturur ve sonunda siler.

Çalıştırma: python 09_subusers.py
"""
import secrets
import time

from vatansms_client import env, print_json, run, sms_post, wp_request

SMS_CREDIT_LIMIT = 0  # alt kullanıcıya aktarılacak SMS kredisi (ana hesaptan düşülür)
WP_CREDIT_LIMIT = 0   # alt kullanıcıya aktarılacak WhatsApp kredisi (ana hesaptan düşülür)


def main() -> None:
    # 1) Alt kullanıcıya verilecek başlığın id'sini bul (ana hesabın başlıkları)
    senders = sms_post("/api/v1/senders", {}).get("data") or []
    sender = next((s for s in senders if s["sender"] == env("VATANSMS_SENDER")), None)
    if not sender:
        raise SystemExit(f'"{env("VATANSMS_SENDER")}" başlığı bulunamadı.')

    # 2) Oluştur. Kullanıcı adı, telefon ve e-posta sistem genelinde benzersiz olmalıdır.
    suffix = str(int(time.time() * 1000))[-7:]
    sub_user = {
        "name": "Kadıköy",
        "surname": "Şubesi",
        "username": f"sube_{suffix}",
        "password": f"{secrets.token_urlsafe(6)}!7a",  # alt kullanıcının panel giriş şifresi
        "phone": f"+90500{suffix}",  # ülke koduyla
        "email": f"sube_{suffix}@example.com",
        "sms_credit_limit": SMS_CREDIT_LIMIT,
        "wp_credit_limit": WP_CREDIT_LIMIT,
        "senders": [sender["id"]],
    }
    created = wp_request("POST", "/subuser", json=sub_user)
    print(f"Oluşturma: {created['data']}")  # "işlem başarılı"

    # 3) Yanıt id döndürmediği için listeden kullanıcı adıyla bul
    users = wp_request("GET", "/subuser").get("data") or []  # alt kullanıcı yoksa null döner
    mine = next((u for u in users if u["username"] == sub_user["username"]), None)
    if not mine:
        raise SystemExit("Oluşturulan alt kullanıcı listede bulunamadı.")
    print(f"\nToplam {len(users)} alt kullanıcı. Yeni alt kullanıcının id'si: {mine['id']}")

    # 4) Tek alt kullanıcıyı getir
    detail = wp_request("GET", f"/subuser/{mine['id']}")
    print_json("Alt kullanıcı", detail["data"])  # sms_credit, wp_credit, sendername (alt kullanıcının kendi başlık kayıtları)

    # 5) Güncelle: tüm alanları gönderin; senders'a korunacak başlıkların hepsini (ana hesap id'leri) yazın
    updated = wp_request("PUT", f"/subuser/{mine['id']}", json={
        "name": "Kadıköy",
        "surname": "Merkez Şubesi",
        "username": sub_user["username"],
        "phone": sub_user["phone"],
        "email": sub_user["email"],
        "senders": [sender["id"]],
    })
    print(f"\nGüncellendi: {updated['data']['surname']}")

    # 6) Sil: alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir
    removed = wp_request("DELETE", f"/subuser/{mine['id']}")
    print(f"\n{removed['data']}")


if __name__ == "__main__":
    run(main)
