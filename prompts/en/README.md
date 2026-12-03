# Ready-made prompts for AI assistants (English)

English versions of the prompts in [`prompts/`](../). AI models tend to follow English instructions most precisely,
so we recommend these even if your project is in Turkish. Türkçe sürümler: [`prompts/`](../).

## How to use

1. First give the assistant [`llms-full.txt`](../../llms-full.txt) (attach the file or paste its content).
   It is the verified API reference and keeps the assistant from inventing endpoints or field names.
2. Then copy one of the prompts below and fill in the `[bracketed]` parts for your project.

If you use an assistant that works inside your codebase (Cursor, Copilot …), copy `llms-full.txt` into
your project and mention the file name in the prompt.

| Prompt | Use case |
|---|---|
| [otp-integration.md](otp-integration.md) | SMS verification codes for sign-up, login (2FA), password reset |
| [notifications.md](notifications.md) | Order, shipping, appointment notifications (WhatsApp / SMS, scheduled, cancellation) |
| [whatsapp-inbox.md](whatsapp-inbox.md) | Show and answer incoming WhatsApp messages in your own CRM / support screen |
| [delivery-reports.md](delivery-reports.md) | Track delivery reports in your own system and WhatsApp → SMS fallback |
| [review-integration.md](review-integration.md) | Review an existing VatanSMS integration for mistakes |

> Test the generated code with your own test number before going live.
> Never put your API key in a prompt; the assistant should read it from environment variables.
