// 15 - Webhook alıcısı: VatanSMS'ten gelen olayları kendi sunucunuzda alın
//   POST /webhooks/channel : WhatsApp Business, Web Chat ve Instagram olayları
//                            Doğrulama: X-Webhook-Secret header'ı, webhook'u kaydederken verdiğiniz secret ile aynı olmalı.
//   POST /webhooks/flow    : Flow API kanalı bot yanıtları (senaryo 14)
//                            Doğrulama: X-Signature = "sha256=" + hex(HMAC-SHA256(secret, X-Timestamp + "." + ham gövde))
//
// Kurallar: adres herkese açık https olmalı; 2xx dönmeyen ya da geç yanıt veren (WhatsApp Business / Web Chat /
// Instagram 10 sn, Flow 5 sn) çağrılar tekrar denenmez. Olayı hızlıca kuyruğa alıp hemen 200 dönün.
// Yerelde denemek için adresinizi bir tünel servisiyle (ör. cloudflared, ngrok) dışarı açın.
// Webhook kaydı ve olay biçimleri: docs/webhooks.md
//
// Çalıştırma: node 15-webhook-receiver.js
import { createServer } from 'node:http';
import { createHmac, timingSafeEqual } from 'node:crypto';
import { env } from './lib/client.js';

const PORT = Number(process.env.WEBHOOK_PORT || 3000);
const MAX_SKEW_SECONDS = 300; // Flow imzasında kabul edilen en fazla saat farkı

function safeEqual(a, b) {
  const x = Buffer.from(a ?? '');
  const y = Buffer.from(b ?? '');
  return x.length === y.length && timingSafeEqual(x, y);
}

function verifyChannel(headers) {
  return safeEqual(headers['x-webhook-secret'], env('WEBHOOK_SECRET'));
}

function verifyFlow(headers, rawBody) {
  const timestamp = headers['x-timestamp'] ?? '';
  if (Math.abs(Date.now() / 1000 - Number(timestamp)) > MAX_SKEW_SECONDS) return false;
  const expected = 'sha256=' + createHmac('sha256', env('FLOW_CALLBACK_SECRET')).update(`${timestamp}.`).update(rawBody).digest('hex');
  return safeEqual(headers['x-signature'], expected);
}

function handleChannelEvent(event) {
  const d = event.data ?? {};
  switch (event.event_type) {
    case 'message.received': // WhatsApp Business
      console.log(`[WA Business] ${d.from} yazdı: ${d.message_payload?.text_message?.message ?? `(tip ${d.message_type})`}`);
      break;
    case 'message.status': // WhatsApp Business serbest mesaj durumu (senaryo 11)
      console.log(`[WA Business] ${d.message_id} -> ${d.status}${d.error_code ? ` (hata ${d.error_code})` : ''}`);
      break;
    case 'campaign.progress': // WhatsApp Business kampanya mesajı durumu (senaryo 10)
      for (const r of d.completed_reports ?? []) console.log(`[WA Business] kampanya ${d.campaign_id}: ${r.to} -> ${r.status}`);
      break;
    case 'webchat.message.received':
      console.log(`[Web Chat] sohbet #${d.chat_id} ${d.visitor_name || d.visitor_email}: ${d.text}`);
      break;
    case 'instagram.message.received':
      console.log(`[Instagram] ${d.igsid}: ${d.text || `(medya, tip ${d.message_type})`}`);
      break;
    default:
      console.log(`[${event.event_type}]`, JSON.stringify(d));
  }
}

function handleFlowEvent(event) {
  // type: text | media | buttons | list | handoff
  if (event.type === 'text') console.log(`[Flow] ${event.contact_id} <- ${event.text}`);
  else if (event.type === 'buttons') console.log(`[Flow] ${event.contact_id} <- ${event.buttons.body} [${event.buttons.buttons.map((b) => b.title).join(' | ')}]`);
  else if (event.type === 'list') console.log(`[Flow] ${event.contact_id} <- ${event.list.body} (liste)`);
  else if (event.type === 'media') console.log(`[Flow] ${event.contact_id} <- ${event.media.media_type}: ${event.media.url}`);
  else if (event.type === 'handoff') console.log(`[Flow] ${event.contact_id}: bot konuşmayı temsilciye devretti`);
}

createServer((req, res) => {
  const chunks = [];
  req.on('data', (c) => chunks.push(c));
  req.on('end', () => {
    const raw = Buffer.concat(chunks);
    const isChannel = req.method === 'POST' && req.url === '/webhooks/channel';
    const isFlow = req.method === 'POST' && req.url === '/webhooks/flow';
    if (!isChannel && !isFlow) {
      res.writeHead(404).end();
      return;
    }
    const ok = isChannel ? verifyChannel(req.headers) : verifyFlow(req.headers, raw);
    if (!ok) {
      res.writeHead(401).end();
      return;
    }
    res.writeHead(200).end('ok'); // önce yanıt verin, işleme sonra
    try {
      const event = JSON.parse(raw.toString('utf8'));
      isChannel ? handleChannelEvent(event) : handleFlowEvent(event);
    } catch (err) {
      console.error('Olay işlenemedi:', err.message);
    }
  });
}).listen(PORT, () => console.log(`Webhook alıcısı dinliyor: http://localhost:${PORT}/webhooks/channel ve /webhooks/flow`));
