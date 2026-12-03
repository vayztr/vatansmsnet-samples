// 00 - Kurulum kontrolü
// API anahtarınızın çalıştığını doğrular. .env dosyasına yazmanız gereken
// SMS başlığını (VATANSMS_SENDER) ve WhatsApp cihazının reg_id değerini (VATANSMS_REG_ID) listeler.
//
// Çalıştırma: dotnet run -- 00-check-setup
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class CheckSetup
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // SMS başlıkları: POST /api/v1/senders  (api_key gövdede)
        var senders = (await client.SmsPostAsync("/api/v1/senders", new JsonObject()))["data"] as JsonArray ?? [];
        Console.WriteLine("\nSMS başlıklarınız (VATANSMS_SENDER):"); // kayıt yoksa data: null döner
        if (senders.Count == 0) Console.WriteLine("  - Tanımlı başlık yok. Panelden başlık başvurusu yapın.");
        foreach (var s in senders) Console.WriteLine($"  - {s?["sender"]}");

        // WhatsApp cihazları: GET /wp/device  (X-Api-Key header)
        var devices = (await client.WpRequestAsync(HttpMethod.Get, "/wp/device"))["data"] as JsonArray ?? [];
        Console.WriteLine("\nWhatsApp cihazlarınız (VATANSMS_REG_ID):");
        if (devices.Count == 0) Console.WriteLine("  - Bağlı cihaz yok. Panelden WhatsApp numaranızı bağlayın.");
        foreach (var d in devices)
        {
            var logout = d?["logout_date"]?.GetValue<string>() ?? "";
            var status = logout.Length > 0 ? $"bağlantı kopmuş ({logout})" : "bağlı";
            Console.WriteLine($"  - reg_id: {d?["registration_id"]}  numara: {d?["device_number"]}  durum: {status}");
        }

        Console.WriteLine("\nKurulum tamam: API anahtarınız çalışıyor.");
    }
}
