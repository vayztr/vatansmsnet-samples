# Prompt: Incoming WhatsApp messages (CRM / support inbox)

Give the assistant `llms-full.txt` first, then copy the text below.

---

The attached `llms-full.txt` is the reference for the VatanSMS.Net API. Use only the endpoints and field names defined there.

My project: **[language / framework, e.g. Next.js + Node API, Laravel, ASP.NET Core]**
Language of the UI: **[Turkish]**

I want to show incoming VatanSMS WhatsApp messages in my own support screen and reply to them. Write:

1. A server-side VatanSMS client; on WhatsApp endpoints the key goes in the `X-Api-Key` header (from `VATANSMS_API_KEY`).
   The key must never reach the browser; the frontend only calls my own API.
2. Endpoints in my API:
   - Chat list → `GET /whatsapp/incomingchats` (20 per page; `get_unread`, `with` filters). `chats` may be null — treat as empty.
   - Messages of a chat → `GET /whatsapp/incomingmessages?chat=<chat>&direction=2` (newest first; reverse to oldest-first in the UI).
   - Media → proxy the raw bytes of `GET /whatsapp/file/<file>`; URL-encode the file name, pass through `Content-Type`.
   - Mark as read → `POST /whatsapp/readchat { main_phone, chat: <with> }`. `chat` takes `with`, not the chat key.
   - Reply → `POST /bulk/wp/nton` with `reg_id` = the chat's `regid`, `target` = `"+" + with` (do not prefix +90).
3. Sender distinction in message bubbles: `sendby == main_phone` means we sent it.
4. Parse time fields as timezone-aware (RFC 3339).
5. Periodic refresh (e.g. every 10 s) is enough for new messages; refresh only the open chat frequently.
6. Put the key prerequisite in the error / empty-state text: if the account has no active "Gelen Mesajlar" (Incoming Messages)
   package, or the WhatsApp device was connected before the package was bought, the list stays empty and the device must be reconnected.

At the end, list the files and endpoints you added.
