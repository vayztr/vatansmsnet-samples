"""07 - WhatsApp cihaz bağlama ve kontrol (kendi paneli olan firmalar için)

  connect: POST /wp/login/code     -> eşleştirme kodu ve regId alır
           POST /wp/device/check   -> bağlantı tamamlanana kadar sorgular
  list   : GET  /wp/device         -> bağlı cihazları listeler
  logout : POST /wp/logout/:reg_id -> cihazın WhatsApp bağlantısını sonlandırır

Önemli:
 - Bağlantı, /wp/device/check yanıtında "is_connect": true görüldüğünde tamamlanır ve cihaz hesaba o anda
   kaydedilir. Kod girildikten sonra bu ucu mutlaka çağırın; çağrılmazsa cihaz listede görünmez.
 - Cihazı kaldırmak için /wp/logout/:reg_id kullanın. DELETE /wp/delete/:reg_id yalnızca kaydı siler,
   telefondaki WhatsApp bağlantısını sonlandırmaz.
 - Gelen mesajları almak (senaryo 04) için hesapta Gelen Mesajlar paketi cihaz BAĞLANMADAN ÖNCE aktif olmalıdır.
 - Hesabın cihaz hakkı doluysa: "maksimum cihaz sayısına ulaşıldı, ..." hatası döner.

Çalıştırma:
  python 07_whatsapp_device.py connect 05551234567   # telefonu bağlar
  python 07_whatsapp_device.py list
  python 07_whatsapp_device.py logout <reg_id>
"""
import sys
import time
from urllib.parse import quote

from vatansms_client import normalize_phone, print_json, run, wp_request

POLL_INTERVAL_SECONDS = 5
MAX_WAIT_SECONDS = 3 * 60
USAGE = "Kullanım: python 07_whatsapp_device.py connect <telefon> | list | logout <reg_id>"


def connect(phone_arg: str) -> None:
    phone = normalize_phone(phone_arg)  # ülke kodu zorunlu: +905551234567

    # 1) Eşleştirme kodu al
    login = wp_request("POST", "/wp/login/code", json={"phone": phone})["data"]
    code, reg_id = login["code"], login["regId"]  # dikkat: bu uçta alan adı "regId"
    print(f"\nEşleştirme kodu: {code}")
    print('Telefonda: WhatsApp > Bağlı cihazlar > Cihaz bağla > "Bunun yerine telefon numarasıyla bağla"')
    print("adımlarını izleyip bu kodu girin. Bağlantı bekleniyor...")

    # 2) Bağlantı tamamlanana kadar sorgula
    deadline = time.monotonic() + MAX_WAIT_SECONDS
    while time.monotonic() < deadline:
        time.sleep(POLL_INTERVAL_SECONDS)
        check = wp_request("POST", "/wp/device/check", json={"reg_id": reg_id, "phone": phone})["data"]
        if check.get("is_connect"):
            print(f"\nBağlandı. reg_id: {reg_id}")
            print("Bu değeri gönderimlerde kullanmak için .env dosyasına VATANSMS_REG_ID olarak yazın.")
            return
    print("\nSüre doldu, bağlantı tamamlanmadı. Yeni kod almak için komutu tekrar çalıştırın.")


def list_devices() -> None:
    devices = wp_request("GET", "/wp/device").get("data") or []
    if not devices:
        print("Bağlı cihaz yok.")
    for d in devices:
        status = f"bağlantı kopmuş ({d['logout_date']})" if d.get("logout_date") else "bağlı"
        print(f"reg_id: {d['registration_id']}  numara: {d['device_number']}  "
              f"ad: {d.get('push_name') or '-'}  durum: {status}")


def logout(reg_id: str) -> None:
    res = wp_request("POST", f"/wp/logout/{quote(reg_id, safe='')}")
    print_json("Yanıt", res)
    # data.is_loged True ise bağlantı sonlandırıldı; cihaz listede "bağlantı kopmuş" olarak görünür.
    ok = isinstance(res.get("data"), dict) and res["data"].get("is_loged")
    print("\nCihazın bağlantısı sonlandırıldı." if ok else "\nBağlantı sonlandırılamadı.")


def main() -> None:
    args = sys.argv[1:]
    command = args[0] if args else ""
    if command == "connect" and len(args) > 1:
        connect(args[1])
    elif command == "list":
        list_devices()
    elif command == "logout" and len(args) > 1:
        logout(args[1])
    else:
        print(USAGE)


if __name__ == "__main__":
    run(main)
