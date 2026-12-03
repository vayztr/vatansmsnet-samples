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
// Bu örnek .NET'in yerleşik HttpListener'ını kullanır; ASP.NET Core'da aynı doğrulamayı bir endpoint içinde yapın.
//
// Çalıştırma: dotnet run -- 15-webhook-receiver
using System.Net;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WebhookReceiver
{
    private const int MaxSkewSeconds = 300; // Flow imzasında kabul edilen en fazla saat farkı

    public static bool VerifyChannel(string? header, string secret) =>
        secret.Length > 0 && CryptographicOperations.FixedTimeEquals(
            Encoding.UTF8.GetBytes(header ?? ""), Encoding.UTF8.GetBytes(secret));

    public static bool VerifyFlow(string? timestamp, string? signature, byte[] rawBody, string secret)
    {
        if (!long.TryParse(timestamp, out var ts) || Math.Abs(DateTimeOffset.UtcNow.ToUnixTimeSeconds() - ts) > MaxSkewSeconds)
            return false;
        var data = Encoding.UTF8.GetBytes(timestamp + ".").Concat(rawBody).ToArray();
        var expected = "sha256=" + Convert.ToHexString(HMACSHA256.HashData(Encoding.UTF8.GetBytes(secret), data)).ToLowerInvariant();
        return CryptographicOperations.FixedTimeEquals(Encoding.UTF8.GetBytes(signature ?? ""), Encoding.UTF8.GetBytes(expected));
    }

    private static void HandleChannel(JsonNode e)
    {
        var d = e["data"];
        switch (e["event_type"]?.GetValue<string>())
        {
            case "message.received": // WhatsApp Business
                Console.WriteLine($"[WA Business] {d?["from"]} yazdı: {d?["message_payload"]?["text_message"]?["message"] ?? $"(tip {d?["message_type"]})"}");
                break;
            case "message.status": // WhatsApp Business serbest mesaj durumu (senaryo 11)
                Console.WriteLine($"[WA Business] {d?["message_id"]} -> {d?["status"]} {(d?["error_code"] is null ? "" : $"(hata {d["error_code"]})")}");
                break;
            case "campaign.progress": // WhatsApp Business kampanya mesajı durumu (senaryo 10)
                foreach (var r in d?["completed_reports"] as JsonArray ?? [])
                    Console.WriteLine($"[WA Business] kampanya {d?["campaign_id"]}: {r?["to"]} -> {r?["status"]}");
                break;
            case "webchat.message.received":
                Console.WriteLine($"[Web Chat] sohbet #{d?["chat_id"]} {d?["visitor_name"]}: {d?["text"]}");
                break;
            case "instagram.message.received":
                Console.WriteLine($"[Instagram] {d?["igsid"]}: {d?["text"]}");
                break;
            default:
                Console.WriteLine($"[{e["event_type"]}] {d?.ToJsonString()}");
                break;
        }
    }

    private static void HandleFlow(JsonNode e)
    {
        var c = e["contact_id"];
        switch (e["type"]?.GetValue<string>()) // text | media | buttons | list | handoff
        {
            case "text": Console.WriteLine($"[Flow] {c} <- {e["text"]}"); break;
            case "buttons":
                var titles = string.Join(" | ", (e["buttons"]?["buttons"] as JsonArray ?? []).Select(b => b?["title"]?.ToString()));
                Console.WriteLine($"[Flow] {c} <- {e["buttons"]?["body"]} [{titles}]");
                break;
            case "list": Console.WriteLine($"[Flow] {c} <- {e["list"]?["body"]} (liste)"); break;
            case "media": Console.WriteLine($"[Flow] {c} <- {e["media"]?["media_type"]}: {e["media"]?["url"]}"); break;
            case "handoff": Console.WriteLine($"[Flow] {c}: bot konuşmayı temsilciye devretti"); break;
        }
    }

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var channelSecret = Env.Get("WEBHOOK_SECRET");
        var flowSecret = Env.Get("FLOW_CALLBACK_SECRET");
        var port = Env.Get("WEBHOOK_PORT", required: false) is { Length: > 0 } p ? p : "3000";

        using var listener = new HttpListener();
        listener.Prefixes.Add($"http://localhost:{port}/webhooks/");
        listener.Start();
        Console.WriteLine($"Webhook alıcısı dinliyor: http://localhost:{port}/webhooks/channel ve /webhooks/flow");

        while (true)
        {
            var ctx = await listener.GetContextAsync();
            using var ms = new MemoryStream();
            await ctx.Request.InputStream.CopyToAsync(ms);
            var raw = ms.ToArray();
            var path = ctx.Request.Url?.AbsolutePath;

            bool? ok = (ctx.Request.HttpMethod, path) switch
            {
                ("POST", "/webhooks/channel") => VerifyChannel(ctx.Request.Headers["X-Webhook-Secret"], channelSecret),
                ("POST", "/webhooks/flow") => VerifyFlow(ctx.Request.Headers["X-Timestamp"], ctx.Request.Headers["X-Signature"], raw, flowSecret),
                _ => null,
            };
            ctx.Response.StatusCode = ok switch { null => 404, false => 401, true => 200 }; // önce yanıt verin, işleme sonra
            ctx.Response.Close();
            if (ok != true) continue;

            try
            {
                var e = JsonNode.Parse(raw)!;
                if (path == "/webhooks/channel") HandleChannel(e); else HandleFlow(e);
            }
            catch (Exception ex) when (ex is System.Text.Json.JsonException or InvalidOperationException)
            {
                Console.WriteLine($"Olay işlenemedi: {ex.Message}");
            }
        }
    }
}
