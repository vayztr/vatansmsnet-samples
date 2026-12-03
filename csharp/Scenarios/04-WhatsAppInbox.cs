// 04 - Gelen WhatsApp mesajları ve iki yönlü sohbet (CRM / destek ekranı)
//   1) GET  /whatsapp/incomingchats             -> sohbet listesi (her sohbetin son mesajı + okunmamış sayısı)
//   2) GET  /whatsapp/incomingmessages?chat=... -> bir sohbetin mesaj geçmişi
//   3) GET  /whatsapp/file/:filename            -> mesajdaki medyayı (görsel, PDF, ses...) indirir
//   4) POST /whatsapp/readchat                  -> sohbeti okundu olarak işaretler
//   5) POST /bulk/wp/nton                       -> müşteriye yanıt gönderir
//
// ÖN KOŞUL: Hesabınızda aktif "Gelen Mesajlar" paketi olmalıdır. Paket yoksa gelen mesajlar sisteme
// hiç kaydedilmez ve sohbet listesi boş döner. Paketi WhatsApp cihazınızı bağladıktan SONRA aldıysanız
// cihazı panelden çıkış yapıp yeniden bağlayın; paket bilgisi cihaza bağlantı sırasında iletilir.
//
// Sohbet alanları:
//   main_phone : sizin WhatsApp numaranız, "+" olmadan (ör. 905321112233)
//   with       : müşterinin numarası
//   chat       : sohbet anahtarı = main_phone + "-" + with  (mesaj geçmişi için kullanılır)
//
// Çalıştırma: dotnet run -- 04-whatsapp-inbox
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WhatsAppInbox
{
    private static readonly bool SendReply = false; // true yaparsanız ilk okunmamış sohbete örnek yanıt gönderilir

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // 1) Okunmamış mesajı olan sohbetler (sayfa başına 20 sohbet, en yeni en üstte)
        var chatsRes = (await client.WpRequestAsync(HttpMethod.Get, "/whatsapp/incomingchats",
            query: new Dictionary<string, string> { ["page"] = "1", ["get_unread"] = "true" }))["data"]!;
        var chats = chatsRes["chats"] as JsonArray ?? []; // sonuç yoksa null döner
        Console.WriteLine($"Toplam okunmamış mesaj: {chatsRes["total_unread_count"]}");
        if (chats.Count == 0)
        {
            Console.WriteLine("Okunmamış sohbet yok.");
            return;
        }
        foreach (var c in chats)
            Console.WriteLine($"- {c?["with"]}: {c?["unread_count"]} okunmamış | son mesaj: {c?["text"]}");

        var chat = chats[0]!;
        var with = chat["with"]!.GetValue<string>();

        // 2) Mesaj geçmişi. direction=2: mesaj zamanına göre en yeniden eskiye. Sayfa başına 20 mesaj.
        var messages = (await client.WpRequestAsync(HttpMethod.Get, "/whatsapp/incomingmessages",
            query: new Dictionary<string, string>
            {
                ["chat"] = chat["chat"]!.GetValue<string>(), ["page"] = "1", ["direction"] = "2",
            }))["data"] as JsonArray ?? [];
        Console.WriteLine($"\n{with} ile son mesajlar:");
        foreach (var m in messages.Reverse())
        {
            var who = m?["sendby"]?.GetValue<string>() == m?["main_phone"]?.GetValue<string>() ? "Siz" : "Müşteri";
            var file = m?["file"]?.GetValue<string>() ?? "";
            Console.WriteLine($"[{m?["time"]}] {who}: {m?["text"]}{(file.Length > 0 ? $"  (ek: {file})" : "")}");
        }

        // 3) Medya ekleri. "file" alanındaki ad URL'de kodlanarak kullanılmalıdır (boşluk vb. içerebilir).
        foreach (var m in messages)
        {
            var file = m?["file"]?.GetValue<string>() ?? "";
            if (file.Length == 0) continue;
            var (bytes, contentType) = await client.WpDownloadAsync($"/whatsapp/file/{Uri.EscapeDataString(file)}");
            Directory.CreateDirectory("downloads");
            var target = Path.Combine("downloads", Path.GetFileName(file));
            await File.WriteAllBytesAsync(target, bytes);
            Console.WriteLine($"İndirildi: {target} ({contentType}, {bytes.Length} bayt)");
        }

        // 4) Okundu işaretle. DİKKAT: "chat" alanına sohbet anahtarı değil, müşterinin numarası (with) gönderilir.
        //    Yanlış değer gönderilirse de 200 döner ama hiçbir mesaj işaretlenmez.
        await client.WpPostJsonAsync("/whatsapp/readchat", new JsonObject
        {
            ["main_phone"] = chat["main_phone"]!.GetValue<string>(),
            ["chat"] = with,
        });
        Console.WriteLine("\nSohbet okundu olarak işaretlendi.");

        // 5) Yanıt gönder (mesajın geldiği cihazdan)
        if (SendReply)
        {
            var regId = chat["regid"]?.GetValue<string>();
            var reply = await client.WpPostJsonAsync("/bulk/wp/nton", new JsonObject
            {
                ["messages"] = new JsonArray(new JsonObject
                {
                    ["reg_id"] = string.IsNullOrEmpty(regId) ? Env.Get("VATANSMS_REG_ID") : regId,
                    // "with" ülke koduyla gelir (yabancı numara olabilir); +90 eklemeyin, yalnızca "+" ekleyin.
                    ["target"] = with.StartsWith('+') ? with : "+" + with,
                    ["message"] = "Merhaba, mesajınızı aldık. En kısa sürede dönüş yapacağız.",
                }),
            });
            Console.WriteLine($"Yanıt gönderildi. reportId: {reply["reports"]?[0]?["reportId"]}");
        }
    }
}
