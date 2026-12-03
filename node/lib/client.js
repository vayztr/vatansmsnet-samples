// VatanSMS.Net API için küçük, bağımlılıksız istemci.
// Node.js 18+ (yerleşik fetch, FormData, Blob kullanılır).
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

// ---------------------------------------------------------------------------
// .env yükleme (repo kökündeki .env dosyası tüm diller için ortaktır)
// ---------------------------------------------------------------------------
const envPath = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '.env');
if (existsSync(envPath)) {
  for (const line of readFileSync(envPath, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/);
    if (m && process.env[m[1]] === undefined) {
      process.env[m[1]] = m[2].replace(/^["']|["']$/g, '');
    }
  }
}

export function env(name, { required = true } = {}) {
  const value = process.env[name] ?? '';
  if (required && !value) {
    console.error(`HATA: ${name} tanımlı değil. .env.example dosyasını .env olarak kopyalayıp doldurun.`);
    process.exit(1);
  }
  return value;
}

const BASE_URL = (process.env.VATANSMS_BASE_URL || 'https://api.vatansms.net').replace(/\/+$/, '');

export class ApiError extends Error {
  constructor(status, body) {
    super(`HTTP ${status}: ${extractMessage(body)}`);
    this.status = status;
    this.body = body;
  }
}

// Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır.
function extractMessage(body) {
  if (body && typeof body === 'object') {
    // v1 uçları (WhatsApp Business, Web Chat, Instagram): { message, errors: [{ field, code, message }] }
    if (Array.isArray(body.errors) && body.errors.length > 0) {
      const details = body.errors.map((e) => (e.field ? `${e.field}: ` : '') + e.message).join('; ');
      return `${body.message ?? 'Hata'} (${details})`;
    }
    for (const key of ['description', 'message', 'data']) {
      if (typeof body[key] === 'string' && body[key]) return body[key];
    }
    return JSON.stringify(body);
  }
  const text = String(body ?? '').trim();
  if (text.startsWith('<')) return 'JSON olmayan yanıt (HTML); servis geçici olarak erişilemiyor olabilir, biraz sonra tekrar deneyin';
  return text.length > 200 ? `${text.slice(0, 200)}…` : text;
}

async function send(method, path, { json, form, query, headers = {} } = {}) {
  const url = new URL(BASE_URL + path);
  for (const [k, v] of Object.entries(query ?? {})) url.searchParams.set(k, String(v));

  const init = { method, headers: { Accept: 'application/json', ...headers } };
  if (json !== undefined) {
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(json);
  } else if (form !== undefined) {
    init.body = form; // FormData: Content-Type (boundary) fetch tarafından eklenir
  }

  const res = await fetch(url, init);
  const text = await res.text();
  let body;
  try { body = text ? JSON.parse(text) : null; } catch { body = text; }

  // SMS uçları hatada da 200 dönebilecek "status": "ERROR" alanına sahiptir.
  if (!res.ok || (body && body.status === 'ERROR')) throw new ApiError(res.status, body);
  return body;
}

// ---------------------------------------------------------------------------
// SMS API: api_key istek gövdesinde gönderilir (header yeterli değildir).
// ---------------------------------------------------------------------------
export function smsPost(path, payload) {
  return send('POST', path, { json: { api_key: env('VATANSMS_API_KEY'), ...payload } });
}

// ---------------------------------------------------------------------------
// WhatsApp API: api anahtarı X-Api-Key header'ında gönderilir.
// ---------------------------------------------------------------------------
export function wpRequest(method, path, options = {}) {
  return send(method, path, {
    ...options,
    headers: { 'X-Api-Key': env('VATANSMS_API_KEY'), ...(options.headers ?? {}) },
  });
}

// İkili (binary) yanıt döndüren uçlar için (ör. medya indirme).
export async function wpDownload(path) {
  const res = await fetch(BASE_URL + path, { headers: { 'X-Api-Key': env('VATANSMS_API_KEY') } });
  if (!res.ok) throw new ApiError(res.status, await res.text());
  return {
    contentType: res.headers.get('content-type') ?? 'application/octet-stream',
    bytes: Buffer.from(await res.arrayBuffer()),
  };
}

// ---------------------------------------------------------------------------
// Yardımcılar (bkz. docs/formats.md)
// ---------------------------------------------------------------------------

// Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567"
export function normalizePhone(phone) {
  const digits = String(phone).replace(/\D/g, '');
  if (digits.length < 10) throw new Error(`Geçersiz numara: ${phone}`);
  return '+90' + digits.slice(-10);
}

// Türkiye saatine göre bileşenleri döndürür (sunucunun hangi saat diliminde çalıştığından bağımsız).
function istanbulParts(date) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Europe/Istanbul', hourCycle: 'h23',
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit',
  }).formatToParts(date);
  return Object.fromEntries(parts.map((p) => [p.type, p.value]));
}

// WhatsApp Business numara biçimi: ülke kodu + numara, "+" olmadan: "905551234567"
export function waNumber(phone) {
  return normalizePhone(phone).slice(1);
}

// SMS send_time: "YYYY-MM-DD HH:mm:ss" (Türkiye saati)
export function smsSendTime(date) {
  const p = istanbulParts(date);
  return `${p.year}-${p.month}-${p.day} ${p.hour}:${p.minute}:${p.second}`;
}

// WhatsApp send_date: RFC 3339, saat dilimiyle: "YYYY-MM-DDTHH:mm:ss+03:00"
export function wpSendDate(date) {
  const p = istanbulParts(date);
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}:${p.second}+03:00`;
}

export function printJson(label, value) {
  console.log(`\n${label}:\n${JSON.stringify(value, null, 2)}`);
}

// Örnek dosyaları için ortak hata yakalayıcı
export function run(main) {
  main().catch((err) => {
    console.error(`\nHATA: ${err.message}`);
    if (err.body && typeof err.body === 'object') console.error(JSON.stringify(err.body, null, 2));
    process.exit(1);
  });
}
