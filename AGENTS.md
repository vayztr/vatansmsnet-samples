# AGENTS.md

Instructions for AI coding assistants (Cursor, Copilot, Codex …) working in this repository.

## What is this repo?

**Customer-facing**, runnable integration samples for the VatanSMS.Net SMS and WhatsApp API.
API reference: [`llms-full.txt`](llms-full.txt) (Turkish: [`llms-full.tr.txt`](llms-full.tr.txt)).
Check it first for anything about the API; never invent endpoints, field names or behavior.

If a user opened this repo to add VatanSMS to their own project: read `llms-full.txt`, base your code on the sample
closest to their stack (`node/`, `python/`, `php/`, `csharp/`, `laravel/`), and handle the pitfalls in its
"Common mistakes" section up front.

## Layout

| Folder | Contents | Check command |
|---|---|---|
| `go/` | Go 1.22+, standard library only (`vatansms/` client + `cmd/<scenario>`) | `go vet ./... && go test ./...` |
| `node/` | Node.js 18+, no dependencies (`lib/client.js` + scenarios) | `for f in lib/*.js *.js; do node --check "$f"; done` |
| `python/` | Python 3.9+, `requests` (`vatansms_client.py` + scenarios) | `python -m py_compile *.py` |
| `php/` | PHP 8.1+, curl, no Composer (`VatanSmsClient.php` + scenarios) | `for f in *.php; do php -l "$f"; done` |
| `csharp/` | .NET 8 console, `dotnet run -- <scenario>` | `dotnet build -warnaserror` |
| `laravel/` | Laravel 12 app (service, notification channels, OTP) | `composer install && php artisan test` |
| `docs/` | Authentication, formats, error responses (Turkish) | |
| `prompts/` | Ready-made prompts for customers' own assistants (Turkish; English in `prompts/en/`) | |
| `openapi/` | OpenAPI 3.1 definition (source of truth for the Postman collection) | `npx @redocly/cli lint openapi/openapi.yaml` |
| `postman/` | Generated Postman collection — do not edit by hand; run `sh openapi/build-postman.sh` | |

## Rules

- **Parity across the five languages:** if you change a scenario, update its counterparts in `go/`, `node/`, `python/`, `php/`,
  `csharp/` with the same behavior. Scenario numbers and names are identical in every language (00, 01, 02a …).
- **Verified behavior only:** samples reflect how the API behaves today. When adding an endpoint or behavior, verify it
  with a working request or with the backend team, and update `llms-full.txt`, `llms-full.tr.txt`, `docs/` and
  `openapi/openapi.yaml` together (then regenerate the Postman collection).
- **Public API only:** use only endpoints that are part of the public API (those in `openapi/openapi.yaml`).
- **Secrets:** API keys, real phone numbers or customer data never go into the repo. Configuration is read from `.env` /
  environment variables. Example numbers must be fake, like `05551234567` / `+905551234567`.
- **Dependencies:** plain-language samples stay dependency-free (Python: `requests` only).
- **Language:** the customers are in Türkiye, so code comments, docs and user-facing texts are Turkish; identifiers are English.
  AI-facing files (`llms.txt`, `llms-full.txt`, `prompts/en/`, this file) are English. Commit messages are English.
- **CI:** `ci.yml` runs builds and Laravel tests on every PR (no API calls).
  `smoke.yml` runs only the non-sending scenarios (00, 02b, 05) against the live API every night;
  never add credit-spending scenarios to the smoke test.
