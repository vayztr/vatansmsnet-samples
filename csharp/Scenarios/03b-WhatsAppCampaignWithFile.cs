// 03b - Toplu duyuru / kampanya (WhatsApp, görsel veya PDF ekli)
// İki adımlıdır:
//   1) POST /bulk/preview/wp  (multipart/form-data) -> numaraları kontrol eder, krediyi hesaplar, bir "id" döner
//   2) POST /bulk/wp          (JSON: { id })        -> gönderimi başlatır
// Önizleme 120 saniye geçerlidir; ikinci adımı bu süre içinde çağırın.
//
// Çalıştırma: dotnet run -- 03b-whatsapp-campaign-with-file [dosya-yolu]
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WhatsAppCampaignWithFile
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var filePath = args.Length > 0 ? args[0] : null; // isteğe bağlı: ./kampanya.jpg veya ./katalog.pdf

        using var form = new MultipartFormDataContent
        {
            { new StringContent(Env.Get("VATANSMS_REG_ID")), "reg_id" },
            { new StringContent("Yeni sezon kataloğumuz yayında! Detaylar ekte."), "message" },
            // Numaralar virgülle ayrılır ve MUTLAKA "+" ile başlamalıdır, yoksa geçersiz sayılır.
            { new StringContent(Helpers.NormalizePhone(Env.Get("TEST_PHONE"))), "numbers" },
            { new StringContent("Yeni sezon kataloğu"), "campaign_name" },
            { new StringContent("true"), "now" },
            { new StringContent("1"), "send_speed" },
            // İleri tarih için: "now" = "false", "send_date" = "2026-12-20T10:00:00+03:00"
        };
        if (filePath != null)
            form.Add(new ByteArrayContent(await File.ReadAllBytesAsync(filePath)), "bulk_wp_file", Path.GetFileName(filePath));
        // Numaraları Excel ile yüklemek için: form.Add(new ByteArrayContent(...), "bulk_wp_excel_numbers", "numaralar.xlsx");

        var p = (await client.WpRequestAsync(HttpMethod.Post, "/bulk/preview/wp", form))["data"]!;
        Console.WriteLine($"\nÖnizleme: geçerli {p["count_valid_numbers"]}, geçersiz {p["count_invalid_numbers"]}, " +
                          $"kara listede {p["count_blacklisted_numbers"]}, harcanacak kredi {p["total_wp_credit"]}, " +
                          $"gönderim sonrası kalan {p["wp_credit_after_send"]}");
        if (p["count_invalid_numbers"]!.GetValue<int>() > 0)
            Console.WriteLine($"Geçersiz numaralar: {p["top10_invalid_numbers"]?.ToJsonString()}");

        if (p["count_valid_numbers"]!.GetValue<int>() == 0)
        {
            Console.WriteLine("Gönderilecek geçerli numara yok, gönderim yapılmadı.");
            return;
        }

        var sent = await client.WpPostJsonAsync("/bulk/wp", new JsonObject { ["id"] = p["id"]!.GetValue<string>() });
        Helpers.PrintJson("Gönderim yanıtı", sent);
        Console.WriteLine($"\nreport_id: {sent["data"]?["report_id"]}");
    }
}
