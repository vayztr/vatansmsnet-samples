// 13 - Instagram DM: hesaplar, sohbetler, mesajlar ve yanıt
//   GET  /api/v1/instagram/accounts                                -> bağlı Instagram hesapları
//   GET  /api/v1/instagram/chats?instagram_account_id=             -> sohbetler (cursor ile sayfalı)
//   GET  /api/v1/instagram/messages?instagram_account_id=&igsid=   -> bir sohbetin mesajları
//   POST /api/v1/instagram/message/send                            -> yanıt (metin veya tek medya)
//
// Ön koşul: hesabınızda aktif Instagram lisansı.
// Instagram kuralı: kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz;
// pencere kapalıysa 403 MESSAGING_WINDOW_CLOSED döner. Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: dotnet run -- 13-instagram
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class Instagram
{
    private static readonly bool SendReply = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

    private static string Handle(JsonNode? chat) =>
        chat?["username"]?.GetValue<string>() is { Length: > 0 } u ? u : chat?["igsid"]?.GetValue<string>() ?? "";

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // 1) Hesaplar
        var accounts = (await client.WpRequestAsync(HttpMethod.Get, "/api/v1/instagram/accounts"))["data"] as JsonArray ?? [];
        if (accounts.Count == 0)
        {
            Console.WriteLine("Bağlı Instagram hesabı yok.");
            return;
        }
        foreach (var a in accounts)
        {
            var expired = a?["token_expired"]?.GetValue<bool>() == true ? " (yeniden bağlanmalı)" : "";
            Console.WriteLine($"Hesap #{a?["id"]} @{a?["username"]}{expired}");
        }
        var accountId = accounts[0]!["id"]!.GetValue<long>();

        // 2) Sohbetler
        var chats = (await client.WpRequestAsync(HttpMethod.Get, "/api/v1/instagram/chats",
            query: new Dictionary<string, string> { ["instagram_account_id"] = accountId.ToString(), ["count"] = "20" }))["data"]?["chats"] as JsonArray ?? [];
        if (chats.Count == 0)
        {
            Console.WriteLine("Sohbet yok.");
            return;
        }
        foreach (var c in chats) Console.WriteLine($"  @{Handle(c)} | okunmamış: {c?["unread_count"]}");

        // 3) İlk sohbetin mesajları (en yeni önce). Kişi, igsid ile tanımlanır.
        var chat = chats[0]!;
        var igsid = chat["igsid"]!.GetValue<string>();
        var messages = (await client.WpRequestAsync(HttpMethod.Get, "/api/v1/instagram/messages",
            query: new Dictionary<string, string>
            {
                ["instagram_account_id"] = accountId.ToString(), ["igsid"] = igsid, ["count"] = "20",
            }))["data"]?["messages"] as JsonArray ?? [];
        Console.WriteLine($"\n@{Handle(chat)} ile mesajlar:");
        foreach (var m in messages.Reverse())
        {
            var who = m?["sent_by_us"]?.GetValue<bool>() == true ? "Siz" : "Kişi";
            var text = m?["text"]?.GetValue<string>() is { Length: > 0 } t ? t : $"(medya, tip {m?["message_type"]})";
            Console.WriteLine($"{who}: {text}");
        }

        // 4) Yanıt gönder (metin). Medya için text yerine: media_type = "image", media_url = "https://..."
        if (SendReply)
        {
            var sent = await client.WpPostJsonAsync("/api/v1/instagram/message/send", new JsonObject
            {
                ["instagram_account_id"] = accountId,
                ["to"] = igsid,
                ["text"] = "Merhaba, mesajınız için teşekkürler!",
            });
            Helpers.PrintJson("Gönderildi", sent["data"]);
        }
    }
}
