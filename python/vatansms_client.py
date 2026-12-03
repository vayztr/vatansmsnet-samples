"""VatanSMS.Net API için küçük istemci. Python 3.9+ ve `requests` gerektirir."""
from __future__ import annotations

import json
import os
import re
import sys
from datetime import datetime, timezone, timedelta
from pathlib import Path
from typing import Any

import requests

# ---------------------------------------------------------------------------
# .env yükleme (repo kökündeki .env dosyası tüm diller için ortaktır)
# ---------------------------------------------------------------------------
_ENV_PATH = Path(__file__).resolve().parent.parent / ".env"
if _ENV_PATH.exists():
    for _line in _ENV_PATH.read_text(encoding="utf-8").splitlines():
        _m = re.match(r"^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$", _line)
        if _m and _m.group(1) not in os.environ:
            os.environ[_m.group(1)] = _m.group(2).strip("\"'")

BASE_URL = os.environ.get("VATANSMS_BASE_URL", "https://api.vatansms.net").rstrip("/")
TIMEOUT = 30


def env(name: str, required: bool = True) -> str:
    value = os.environ.get(name, "")
    if required and not value:
        sys.exit(f"HATA: {name} tanımlı değil. .env.example dosyasını .env olarak kopyalayıp doldurun.")
    return value


class ApiError(Exception):
    def __init__(self, status: int, body: Any):
        super().__init__(f"HTTP {status}: {_extract_message(body)}")
        self.status = status
        self.body = body


def _extract_message(body: Any) -> str:
    """Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır."""
    if isinstance(body, dict):
        # v1 uçları (WhatsApp Business, Web Chat, Instagram): {message, errors: [{field, code, message}]}
        errors = body.get("errors")
        if isinstance(errors, list) and errors:
            details = "; ".join((f"{e.get('field')}: " if e.get("field") else "") + str(e.get("message")) for e in errors)
            return f"{body.get('message') or 'Hata'} ({details})"
        for key in ("description", "message", "data"):
            if isinstance(body.get(key), str) and body[key]:
                return body[key]
        return json.dumps(body, ensure_ascii=False)
    text = str(body or "").strip()
    if text.startswith("<"):
        return "JSON olmayan yanıt (HTML); servis geçici olarak erişilemiyor olabilir, biraz sonra tekrar deneyin"
    return text[:200] + ("…" if len(text) > 200 else "")


def _handle(res: requests.Response) -> Any:
    try:
        body = res.json() if res.content else None
    except ValueError:
        body = res.text
    # SMS uçları hata durumunda "status": "ERROR" alanını döner.
    if not res.ok or (isinstance(body, dict) and body.get("status") == "ERROR"):
        raise ApiError(res.status_code, body)
    return body


def sms_post(path: str, payload: dict) -> Any:
    """SMS API: api_key istek gövdesinde gönderilir (header yeterli değildir)."""
    body = {"api_key": env("VATANSMS_API_KEY"), **payload}
    return _handle(requests.post(BASE_URL + path, json=body, timeout=TIMEOUT))


def wp_request(method: str, path: str, **kwargs: Any) -> Any:
    """WhatsApp API: anahtar X-Api-Key header'ında gönderilir.
    kwargs requests'e aynen iletilir: json=..., params=..., data=..., files=..."""
    headers = {"X-Api-Key": env("VATANSMS_API_KEY"), **kwargs.pop("headers", {})}
    return _handle(requests.request(method, BASE_URL + path, headers=headers, timeout=TIMEOUT, **kwargs))


def wp_download(path: str) -> tuple[bytes, str]:
    """İkili (binary) yanıt döndüren uçlar için (ör. medya indirme)."""
    res = requests.get(BASE_URL + path, headers={"X-Api-Key": env("VATANSMS_API_KEY")}, timeout=TIMEOUT)
    if not res.ok:
        raise ApiError(res.status_code, res.text)
    return res.content, res.headers.get("Content-Type", "application/octet-stream")


# ---------------------------------------------------------------------------
# Yardımcılar (bkz. docs/formats.md)
# ---------------------------------------------------------------------------
ISTANBUL = timezone(timedelta(hours=3))  # Türkiye yaz/kış saati uygulamaz: sabit UTC+3


def normalize_phone(phone: str) -> str:
    """Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567"."""
    digits = re.sub(r"\D", "", str(phone))
    if len(digits) < 10:
        raise ValueError(f"Geçersiz numara: {phone}")
    return "+90" + digits[-10:]


def wa_number(phone: str) -> str:
    """WhatsApp Business numara biçimi: ülke kodu + numara, "+" olmadan: "905551234567"."""
    return normalize_phone(phone)[1:]


def sms_send_time(dt: datetime) -> str:
    """SMS send_time: "YYYY-MM-DD HH:mm:ss" (Türkiye saati)."""
    return dt.astimezone(ISTANBUL).strftime("%Y-%m-%d %H:%M:%S")


def wp_send_date(dt: datetime) -> str:
    """WhatsApp send_date: RFC 3339, saat dilimiyle: "YYYY-MM-DDTHH:mm:ss+03:00"."""
    return dt.astimezone(ISTANBUL).isoformat(timespec="seconds")


def print_json(label: str, value: Any) -> None:
    print(f"\n{label}:\n{json.dumps(value, indent=2, ensure_ascii=False)}")


def run(main) -> None:
    """Örnek dosyaları için ortak hata yakalayıcı."""
    try:
        main()
    except ApiError as e:
        print(f"\nHATA: {e}", file=sys.stderr)
        if isinstance(e.body, dict):
            print(json.dumps(e.body, indent=2, ensure_ascii=False), file=sys.stderr)
        sys.exit(1)
