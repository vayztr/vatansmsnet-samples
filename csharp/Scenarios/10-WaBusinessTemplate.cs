// 10 - WhatsApp Business: onaylı şablonla gönderim ve kampanya raporu (resmi WhatsApp API'si)
//   POST /api/v1/wabusiness/template/send          -> şablonla kampanya oluşturur (her alıcıya kendi değişkenleri)
//   GET  /api/v1/wabusiness/campaigns/:id/reports  -> alıcı bazında gönderim durumu
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//  - business_device_id: Panel > WhatsApp Business > Numaralarım sayfasındaki "Phone Number ID" (metin).
//  - template_id: onaylı (APPROVED) şablonun Meta kimliği.
//  - Şablon değişkenleri (params.body) şablondaki sırayla verilir: {{1}}, {{2}} ...
//  - Gönderim hızı için requests_per_minute veya complete_in_seconds zorunludur.
//  - Kara listedeki numaralar atlanır ve yanıtta "warnings" olarak döner.
//
// Çalıştırma: dotnet run -- 10-wabusiness-template
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WaBusinessTemplate
{
    private static readonly Dictionary<int, string> ReportStatus = new()
    {
        [1] = "Bekliyor", [2] = "Gönderildi", [3] = "Başarısız", [4] = "İletildi", [5] = "Okundu", [6] = "Kuyrukta",
    };

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // Örnek şablon gövdesi: "Merhaba {{1}}, {{2}} numaralı siparişiniz kargoya verildi."
        var res = await client.WpPostJsonAsync("/api/v1/wabusiness/template/send", new JsonObject
        {
            ["business_device_id"] = Env.Get("VATANSMS_WABA_PHONE_NUMBER_ID"),
            ["template_id"] = Env.Get("VATANSMS_WABA_TEMPLATE_ID"),
            ["campaign_name"] = "Kargo bildirimi",
            ["requests_per_minute"] = 60,
            // ["send_date"] = "2026-12-20T10:00:00+03:00", // ileri tarihli gönderim
            // Görsel başlıklı şablonlarda: ["image_url"] = "https://.../urun.jpg"
            ["recipients"] = new JsonArray(new JsonObject
            {
                ["to"] = Helpers.WaNumber(Env.Get("TEST_PHONE")), // 905551234567
                ["params"] = new JsonObject
                {
                    ["body"] = new JsonArray(new JsonObject { ["value"] = "Ayşe" }, new JsonObject { ["value"] = "SP-10023" }), // {{1}}, {{2}}
                },
            }),
        });

        Helpers.PrintJson("Yanıt", res);
        var campaignId = res["data"]!["campaign_id"]!.GetValue<long>();
        foreach (var w in res["warnings"] as JsonArray ?? []) Console.WriteLine($"Atlandı: {w?["to"]} ({w?["message"]})");

        // Kampanya kuyruğa alınır; birkaç saniye sonra alıcı bazındaki durumu sorgula.
        // Kesin sonuçlar (iletildi/okundu/başarısız) için webhook kullanın: senaryo 15.
        await Task.Delay(TimeSpan.FromSeconds(10));
        var reports = await client.WpRequestAsync(HttpMethod.Get, $"/api/v1/wabusiness/campaigns/{campaignId}/reports",
            query: new Dictionary<string, string> { ["count"] = "50" });
        Console.WriteLine($"\nKampanya {campaignId} raporu:");
        foreach (var r in reports["data"]?["reports"] as JsonArray ?? [])
        {
            var status = r?["status"]?.GetValue<int>() ?? 0;
            var error = r?["error"]?.GetValue<string>();
            Console.WriteLine($"  {r?["to"]}: {(ReportStatus.TryGetValue(status, out var s) ? s : status.ToString())}" +
                              (string.IsNullOrEmpty(error) ? "" : $" ({error})"));
        }
    }
}
