// 06 - WhatsApp → SMS yedekli gönderim
//   1) POST /bulk/wp/nton                 -> mesajları WhatsApp ile gönderir (her mesaja bir reportId)
//   2) GET  /reports?source=1&report_id=  -> her mesajın durumunu kesinleşene kadar sorgular
//   3) POST /api/v1/NtoN                  -> WhatsApp'a ulaşmayan numaralara aynı mesajı SMS ile gönderir
//
// WhatsApp durumları (docs/status-codes.md):
//   1 Başarılı | 2 Başarısız | 3 Numara WhatsApp kullanmıyor | 4 Beklemede | 5 Duraklatıldı
// 2 ve 3 durumundaki mesajların WhatsApp kredisi otomatik iade edilir; bu örnek onları SMS ile tekrar gönderir.
//
// Gerçek uygulamada reportId'leri veritabanınıza kaydedip sorgulamayı arka plandaki bir işte (cron/queue) yapın;
// bu örnek anlaşılır olması için tek seferde bekler.
//
// Çalıştırma: dotnet run -- 06-whatsapp-sms-fallback
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WhatsAppSmsFallback
{
    private static readonly TimeSpan PollInterval = TimeSpan.FromSeconds(15); // sorgulama aralığı
    private static readonly TimeSpan MaxWait = TimeSpan.FromMinutes(10);      // en fazla bekleme süresi
    private static readonly HashSet<int> FinalStates = [1, 2, 3];
    private static readonly HashSet<int> FallbackStates = [2, 3];

    private record Message(string Phone, string Text);

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // Gönderilecek mesajlar (örnek veri)
        var messages = new[] { new Message(Env.Get("TEST_PHONE"), "Randevunuz yarın saat 15:00'te. İptal için bizi arayın.") };

        // 1) WhatsApp ile gönder
        var items = new JsonArray();
        foreach (var m in messages)
            items.Add(new JsonObject
            {
                ["reg_id"] = Env.Get("VATANSMS_REG_ID"),
                ["target"] = Helpers.NormalizePhone(m.Phone),
                ["message"] = m.Text,
            });
        var sent = await client.WpPostJsonAsync("/bulk/wp/nton", new JsonObject { ["messages"] = items });

        // reportId -> mesaj eşlemesi (yanıt, gönderilen sırayla her mesaj için bir rapor döner)
        var reports = sent["reports"]!.AsArray();
        var pending = new Dictionary<string, Message>();
        for (var i = 0; i < reports.Count; i++) pending[reports[i]!["reportId"]!.GetValue<string>()] = messages[i];
        Console.WriteLine($"{pending.Count} WhatsApp mesajı gönderildi, sonuçlar bekleniyor...");

        // 2) Durumları kesinleşene kadar sorgula
        var fallback = new List<Message>();
        var deadline = DateTime.UtcNow + MaxWait;
        while (pending.Count > 0 && DateTime.UtcNow < deadline)
        {
            await Task.Delay(PollInterval);
            foreach (var (reportId, msg) in pending.ToList())
            {
                var res = await client.WpRequestAsync(HttpMethod.Get, "/reports",
                    query: new Dictionary<string, string> { ["source"] = "1", ["report_id"] = reportId });
                var state = (res["wp"] as JsonArray)?.FirstOrDefault()?["state"]?.GetValue<int>() ?? 4;
                if (!FinalStates.Contains(state)) continue;

                pending.Remove(reportId);
                if (FallbackStates.Contains(state)) fallback.Add(msg);
                Console.WriteLine($"  {Helpers.NormalizePhone(msg.Phone)}: durum {state}");
            }
        }

        // Süre dolduğunda hâlâ bekleyen mesajlar için SMS gönderilmez: WhatsApp mesajı daha sonra
        // iletilirse kişiye aynı mesaj iki kez ulaşır. Bunları bir sonraki kontrolde tekrar sorgulayın.
        foreach (var msg in pending.Values) Console.WriteLine($"  {Helpers.NormalizePhone(msg.Phone)}: hâlâ beklemede");

        // 3) WhatsApp'a ulaşamayanlara SMS gönder
        if (fallback.Count == 0)
        {
            Console.WriteLine("\nSMS ile tekrar gönderilecek numara yok.");
            return;
        }

        var phones = new JsonArray();
        foreach (var m in fallback)
            phones.Add(new JsonObject { ["phone"] = Helpers.NormalizePhone(m.Phone), ["message"] = m.Text });

        var sms = await client.SmsPostAsync("/api/v1/NtoN", new JsonObject
        {
            ["sender"] = Env.Get("VATANSMS_SENDER"),
            ["message_type"] = "turkce",
            ["message_content_type"] = "bilgi",
            ["phones"] = phones,
        });
        Helpers.PrintJson($"\n{fallback.Count} numaraya SMS gönderildi", sms);
    }
}
