// 02a - Sipariş / kargo bildirimi (WhatsApp, kişiye özel mesaj)
// Her alıcıya farklı içerik gönderir: POST /bulk/wp/nton
// Önizleme adımı yoktur, istek kabul edildiği anda gönderim başlar.
//
// Çalıştırma: dotnet run -- 02a-whatsapp-order-notification
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WhatsAppOrderNotification
{
    private record Order(string Phone, string Name, string OrderNo, string Cargo, string Tracking);

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var regId = Env.Get("VATANSMS_REG_ID");

        // Kendi sisteminizden gelen siparişler (örnek veri)
        var orders = new[] { new Order(Env.Get("TEST_PHONE"), "Ayşe", "SP-10023", "Yurtiçi Kargo", "7300123456") };

        var messages = new JsonArray();
        foreach (var o in orders)
        {
            messages.Add(new JsonObject
            {
                ["reg_id"] = regId,
                ["target"] = Helpers.NormalizePhone(o.Phone), // +905551234567
                ["message"] = $"Merhaba {o.Name}, {o.OrderNo} numaralı siparişiniz kargoya verildi.\n" +
                              $"Kargo: {o.Cargo}\nTakip no: {o.Tracking}",
            });
        }

        var response = await client.WpPostJsonAsync("/bulk/wp/nton", new JsonObject
        {
            // ["send_date"] = "2026-12-17T13:15:00+03:00", // ileri tarihli gönderim için (saat dilimi zorunlu)
            ["messages"] = messages,
        });

        Helpers.PrintJson("Yanıt", response);
        // Her mesaj için ayrı bir reportId döner. Teslimat durumunu sorgulamak için saklayın.
        foreach (var r in response["reports"] as JsonArray ?? [])
            Console.WriteLine($"{r?["phone"]} -> reportId: {r?["reportId"]}");
    }
}
