# Prompt: Review an existing VatanSMS integration

Give the assistant `llms-full.txt` first, attach your code that calls VatanSMS, then copy the text below.

---

The attached `llms-full.txt` is the reference for the VatanSMS.Net API. The attached code calls this API.
Review the code against the checklist below. For each item answer **OK / Problem / N/A**;
for problems, point to the line and give the corrected code. Do not assume behavior that is not in the reference.

1. Do SMS endpoints (`/api/v1/*`) send `api_key` in the JSON body? (Header-only returns 400.)
2. Do WhatsApp endpoints send the key in the `X-Api-Key` header? Is an `Authorization` header sent (it must not be)?
3. Is the API key hard-coded, or does it leak client-side (browser, mobile app)?
4. Are numbers normalized to `+90XXXXXXXXXX`? Are numbers without `+` sent to `/bulk/preview/wp`?
5. Is SMS `send_time` `YYYY-MM-DD HH:mm:ss` in Türkiye time? Is WhatsApp `send_date` RFC 3339 with a timezone?
   If the server runs in UTC, is there a time shift?
6. Does error handling only check the HTTP status? Is `status == "ERROR"` checked for SMS?
   Is the error text read from `description` / `message` / `data`?
7. Are the right `message_type` (`turkce` / `normal` / `unicode`) and `message_content_type` (`bilgi` / `ticari`) used?
   Is `add_cancel_link` sent for OTP (it must not be)?
8. Is the `id` of scheduled SMS stored, and is there a cancel flow (`/api/v1/cancel/future-sms`)?
9. In two-step WhatsApp sends, is the preview `id` sent to `/bulk/wp` within 120 seconds? Is `count_valid_numbers == 0` checked?
10. Does the `readchat` call send `with` as `chat`?
11. Are sends done without blocking the user's request (queued)? Is a timeout set? Are permanent errors retried needlessly?
12. OTP: is the code generated with a secure RNG, stored hashed and short-lived, with attempt and resend limits?
13. Reports: are WhatsApp `state` values interpreted correctly (3 = not on WhatsApp, 4 = pending)?
    Are `report/between` dates sent in UTC? Is SMS fallback triggered too early for still-pending WhatsApp messages?

Finish with the 3 most critical problems in priority order.
