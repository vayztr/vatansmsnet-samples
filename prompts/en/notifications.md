# Prompt: Order, shipping and appointment notifications

Give the assistant `llms-full.txt` first, then copy the text below.

---

The attached `llms-full.txt` is the reference for the VatanSMS.Net API. Use only the endpoints and field names defined there.

My project: **[language / framework]**
Notification types: **[e.g. order shipped, appointment reminder (1 hour before), order cancelled]**
Channel: **[WhatsApp / SMS / WhatsApp first]**
Language of message texts: **[Turkish]**

Build a structure that sends these notifications with VatanSMS:

1. Configuration from environment variables: `VATANSMS_API_KEY`, `VATANSMS_SENDER` (SMS sender name), `VATANSMS_REG_ID` (WhatsApp device).
2. VatanSMS client:
   - SMS endpoints (`/api/v1/*`): `api_key` in the JSON body.
   - WhatsApp endpoints: `X-Api-Key` header; do not send an `Authorization` header.
   - Numbers formatted as `+90XXXXXXXXXX`.
   - Date helpers: SMS `send_time` = `YYYY-MM-DD HH:mm:ss` (Europe/Istanbul), WhatsApp `send_date` = RFC 3339 (`+03:00`).
3. For immediate personalized WhatsApp notifications use `POST /bulk/wp/nton`; store each returned `reportId` with its order.
4. For appointment reminders schedule an SMS with `POST /api/v1/NtoN` and `send_time`; store the returned `id` on the
   appointment. If the appointment is cancelled or moved, cancel the scheduled SMS with
   `POST /api/v1/cancel/future-sms { id }` (credits are refunded) and schedule a new one if needed.
5. Send from a **background job/queue**, not inside the user's request. Retry transient errors a limited number of times;
   do not retry permanent errors such as `Invalid sender name`, `cihaz aktif değil`, `yetersiz ... bakiyesi`.
6. Use `message_type: "turkce"` when the text contains Turkish characters and `message_content_type: "bilgi"` (informational).
7. HTTP-mocked tests: the key goes in the body for SMS and in the header for WhatsApp, date formats, and the cancel flow.

At the end, list the files you added and the environment variables I need to set.
