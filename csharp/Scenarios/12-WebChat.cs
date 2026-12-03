// 12 - Web Chat: sitenizdeki sohbet penceresinden gelen mesajlar ve yanıt
//   GET  /api/v1/webchat/chats                -> sohbetler (en yeni önce, cursor ile sayfalı)
//   GET  /api/v1/webchat/chats/:id/messages   -> bir sohbetin mesajları
//   POST /api/v1/webchat/message/send         -> ziyaretçiye yanıt (yalnızca metin)
//
// Ön koşul: hesabınızda aktif Web Chat lisansı. Yeni mesajları anında almak için webhook kullanın (senaryo 15).
// Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: dotnet run -- 12-webchat
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WebChat
{
    private static readonly bool SendReply = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

    private static string? NonEmpty(JsonNode? n) => n?.GetValue<string>() is { Length: > 0 } s ? s : null;

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // 1) Sohbetler. count en fazla 100; sonraki sayfa için yanıttaki next_cursor'u cursor olarak gönderin.
        var chats = (await client.WpRequestAsync(HttpMethod.Get, "/api/v1/webchat/chats",
            query: new Dictionary<string, string> { ["count"] = "20" }))["data"]?["chats"] as JsonArray ?? [];
        if (chats.Count == 0)
        {
            Console.WriteLine("Sohbet yok.");
            return;
        }
        foreach (var c in chats)
        {
            var who = NonEmpty(c?["visitor_name"]) ?? NonEmpty(c?["visitor_email"]) ?? NonEmpty(c?["visitor_phone"]);
            Console.WriteLine($"#{c?["id"]} {who} | okunmamış: {c?["unread_count"]}");
        }

        // 2) İlk sohbetin mesajları (en yeni önce)
        var chatId = chats[0]!["id"]!.GetValue<long>();
        var messages = (await client.WpRequestAsync(HttpMethod.Get, $"/api/v1/webchat/chats/{chatId}/messages",
            query: new Dictionary<string, string> { ["count"] = "20" }))["data"]?["messages"] as JsonArray ?? [];
        Console.WriteLine($"\nSohbet #{chatId}:");
        foreach (var m in messages.Reverse())
            Console.WriteLine($"[{m?["created_at"]}] {m?["author"]}: {m?["text"]}"); // author: visitor | bot | agent

        // 3) Yanıt gönder. API'den gönderilen yanıt sohbet botunu duraklatmaz.
        if (SendReply)
        {
            var sent = await client.WpPostJsonAsync("/api/v1/webchat/message/send", new JsonObject
            {
                ["chat_id"] = chatId,
                ["text"] = "Merhaba, size nasıl yardımcı olabilirim?",
            });
            Helpers.PrintJson("Gönderildi", sent["data"]);
        }
    }
}
