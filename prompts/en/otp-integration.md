# Prompt: OTP (SMS verification code) integration

Give the assistant `llms-full.txt` first, then copy the text below.

---

The attached `llms-full.txt` is the reference for the VatanSMS.Net API. Use only the endpoints and field names defined there.

My project: **[language / framework, e.g. Laravel 12, Express + TypeScript, Django, ASP.NET Core 8]**
Use case: **[e.g. phone verification at sign-up, 2FA at login, password reset]**
Language of user-facing texts (SMS text, API messages): **[Turkish]**

Implement a flow that sends and verifies an SMS verification code using VatanSMS `POST /api/v1/otp`:

1. Configuration: read `VATANSMS_API_KEY` and `VATANSMS_SENDER` from environment variables. Never hard-code the key.
2. A small VatanSMS client: on SMS requests send `api_key` in the JSON body. Throw on non-2xx responses and on
   `status == "ERROR"`; read the message from `description` → `message` → `data`.
3. Normalize phone numbers to `+90XXXXXXXXXX`.
4. Generate a 6-digit code with a cryptographically secure RNG, store it **hashed** for 3 minutes (in the project's cache/DB).
5. Security: max 5 attempts per code; no new code to the same number within 60 seconds; delete the code once verified.
   Also add IP-based rate limiting.
6. Two endpoints: `POST /otp/send { phone }` and `POST /otp/verify { phone, code }`.
   Log VatanSMS errors, show the user a generic message (do not leak API details).
7. The message contains Turkish characters, so use `message_type: "turkce"`; do not send `add_cancel_link` for OTP.
8. Write tests that do not hit VatanSMS (HTTP mocked): assert `api_key` is in the request body, the number is sent as
   `+90…`, and cover correct code, wrong code and resend cooldown.

At the end, briefly list the files you added/changed and how I can try it.
