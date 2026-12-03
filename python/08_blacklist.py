"""08 - Kara liste yönetimi (SMS)

İYS çıkışlarını ve "beni listeden çıkarın" taleplerini kara listeye işler.
Kara listedeki numaralara gönderim yapılmaz; gönderim yanıtında bu numaralar sayılmaz.
  1) POST /api/v1/add/blacklist     -> numara ekler (tek numara)
  2) POST /api/v1/blacklists        -> listeyi getirir (en fazla 10.000 kayıt)
  3) POST /api/v1/delete/blacklist  -> numarayı listeden çıkarır

Numara biçimi: ülke koduyla gönderin (+905551234567). "0555..." biçimi kabul edilmez.
Kara liste API anahtarının ait olduğu kullanıcıya aittir; alt kullanıcıların listeleri ayrıdır.

Çalıştırma: python 08_blacklist.py [numara]
Varsayılan olarak uydurma bir numara (+905000000000) eklenir ve sonunda tekrar silinir.
"""
import sys

from vatansms_client import normalize_phone, run, sms_post


def main() -> None:
    phone = normalize_phone(sys.argv[1] if len(sys.argv) > 1 else "+905000000000")  # +90XXXXXXXXXX

    # 1) Ekle
    added = sms_post("/api/v1/add/blacklist", {"phone": phone})
    print(added["data"])  # "Girdiğiniz telefon numarası(...) başarıyla kara listenize eklendi."
    # Numara zaten listedeyse hata döner: "bu numara ile kayıtlı kayıt zaten bulunmaktadır"

    # 2) Listele. "phone" alanı ülke kodu olmadan sayı olarak, ülke kodu ayrı alanda döner.
    entries = sms_post("/api/v1/blacklists", {}).get("data") or []
    print(f"\nKara listede {len(entries)} numara var. Son eklenenler:")
    for e in entries[-5:]:
        print(f"  +{e['country_code']}{e['phone']} | {e['created_at']} | {e['added_type']}")
    found = any(f"+{e['country_code']}{e['phone']}" == phone for e in entries)
    print(f"{phone} listede: {'evet' if found else 'hayır'}")

    # 3) Sil (numara ülke koduyla, birebir eşleşmeli)
    removed = sms_post("/api/v1/delete/blacklist", {"phone": phone})
    print(f"\n{removed['data']}")
    # Listede olmayan numara için hata döner: "veri/veriler bulunamadı"


if __name__ == "__main__":
    run(main)
