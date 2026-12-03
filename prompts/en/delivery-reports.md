# Prompt: Delivery report tracking and WhatsApp → SMS fallback

Give the assistant `llms-full.txt` first, then copy the text below.

---

The attached `llms-full.txt` is the reference for the VatanSMS.Net API. Use only the endpoints and field names defined there.

My project: **[language / framework]**
My database: **[e.g. PostgreSQL, MySQL]**
Fallback: **[yes: send SMS to numbers WhatsApp could not reach / no: report tracking only]**

Build a structure that writes the delivery status of my VatanSMS sends into my own system:

1. A send-log table: channel (sms/whatsapp), VatanSMS id (for SMS the `id` in the response, for WhatsApp each message's
   `reportId`), phone, message, status, last-checked time.
2. A background job (cron/queue) running every minute that polls unfinished rows:
   - SMS: `POST /api/v1/report/detail { report_id }` → `status_description` ("İletim başarılı." / "İletim başarısız. ..." / empty = pending).
     `data` may be null (rows appear a few seconds after sending); do not send `page`. This endpoint only accepts the main account's key.
   - WhatsApp: `GET /reports?source=1&report_id=<reportId>` → the response is not wrapped in `data`; use `wp[0].state`:
     1 success, 2 failed, 3 not on WhatsApp (final); 4 pending, 5 paused (not final).
3. Update rows that reach a final state and stop polling them. After a reasonable period (e.g. 24 hours) mark rows that
   are still not final as "no result".
4. If fallback is enabled: for WhatsApp rows in state 2 or 3, send the same text as SMS via `POST /api/v1/NtoN` and store
   the new SMS `id`. Do not send SMS for messages still in 4/5 (they may be delivered later → duplicate message).
5. Auth: SMS endpoints take `api_key` in the JSON body, WhatsApp endpoints take the `X-Api-Key` header (from env vars).
6. Rate-limit myself: do not poll the same row more than once a minute; send requests sequentially for large batches.
7. HTTP-mocked tests: state mapping, null `data`, the fallback decision and the "no SMS for still-pending messages" rule.

At the end, explain the files you added, the table, and how to schedule the job.
