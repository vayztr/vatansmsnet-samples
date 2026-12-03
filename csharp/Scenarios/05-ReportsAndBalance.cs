// 05 - Raporlama ve bakiye takibi
//   1) Bakiye: SMS kredisi (POST /api/v1/user/information) ve WhatsApp kredisi (GET /user/detail)
//   2) SMS: son 7 günün gönderimleri (POST /api/v1/report/between) ve bir gönderimin
//      numara bazında sonucu (POST /api/v1/report/detail)
//   3) WhatsApp: son gönderimler (GET /reports/multi) ve bir gönderimin numara bazında sonucu (GET /reports)
//
// Durum kodları ve hangi kimliğin hangi uçla sorgulanacağı: docs/status-codes.md
// SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır.
//
// Çalıştırma: dotnet run -- 05-reports-and-balance [sms-id] [whatsapp-report-id]
//   sms-id             : SMS gönderim yanıtındaki "id" (ör. 14528263)
//   whatsapp-report-id : WhatsApp gönderim yanıtındaki "reportId" / "report_id"
// Verilmezse son gönderimler kullanılır.
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class ReportsAndBalance
{
    private static readonly Dictionary<int, string> WpStates = new()
    {
        [1] = "Başarılı", [2] = "Başarısız", [3] = "WhatsApp kullanmıyor", [4] = "Beklemede", [5] = "Duraklatıldı",
    };

    // report/between start_date / end_date UTC olarak yorumlanır ("YYYY-MM-DD HH:mm:ss").
    // Yanıttaki tarihler ise Türkiye saatiyle döner.
    private static string Utc(DateTimeOffset date) => date.UtcDateTime.ToString("yyyy-MM-dd HH:mm:ss");

    private static string WpState(JsonNode? state)
    {
        var s = state?.GetValue<int>() ?? 0;
        return WpStates.TryGetValue(s, out var text) ? text : s.ToString();
    }

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // 1) Bakiye
        var info = await client.SmsPostAsync("/api/v1/user/information", new JsonObject());
        var detail = await client.WpRequestAsync(HttpMethod.Get, "/user/detail"); // yalnızca kredileri kullanıyoruz
        Console.WriteLine($"SMS kredisi: {info["data"]?["credit"]}   WhatsApp kredisi: {detail["data"]?["wp_credit"]}");

        // 2) SMS raporları
        var now = DateTimeOffset.UtcNow;
        var between = await client.SmsPostAsync("/api/v1/report/between", new JsonObject
        {
            ["start_date"] = Utc(now.AddDays(-7)),
            ["end_date"] = Utc(now),
        });
        var smsList = between["data"] as JsonArray ?? []; // gönderim yoksa null döner
        Console.WriteLine($"\nSon 7 günde {smsList.Count} SMS gönderimi:");
        foreach (var s in smsList.Take(5))
            Console.WriteLine($"  id {s?["id"]} | {s?["created_at"]} | {s?["count"]} numara, {s?["success"]} başarılı, {s?["fail"]} başarısız | {s?["sender"]}");

        var smsId = args.Length > 0 ? long.Parse(args[0]) : smsList.FirstOrDefault()?["id"]?.GetValue<long>();
        if (smsId is long id)
        {
            var rows = (await client.SmsPostAsync("/api/v1/report/detail", new JsonObject { ["report_id"] = id }))["data"] as JsonArray ?? [];
            Console.WriteLine($"\nSMS {id} numara bazında sonuç:");
            foreach (var r in rows)
            {
                var desc = r?["status_description"]?.GetValue<string>();
                Console.WriteLine($"  {r?["phone"]}: {(string.IsNullOrEmpty(desc) ? "Sonuç bekleniyor" : desc)}");
            }
        }

        // 3) WhatsApp raporları
        var multi = await client.WpRequestAsync(HttpMethod.Get, "/reports/multi",
            query: new Dictionary<string, string> { ["source"] = "1", ["page"] = "1", ["count"] = "5" });
        var wpList = multi["wp"] as JsonArray ?? [];
        Console.WriteLine($"\nSon WhatsApp gönderimleri (toplam {multi["wpTotalCount"]}):");
        foreach (var w in wpList)
        {
            var status = w?["state"]?.GetValue<int>() == 1 ? "tamamlandı" : WpState(w?["state"]);
            Console.WriteLine($"  {w?["report_id"]} | {w?["campaign_name"]} | {w?["total_count"]} numara, {w?["success"]} başarılı, {w?["fail"]} başarısız | {status}");
        }

        var wpReportId = args.Length > 1 ? args[1] : wpList.FirstOrDefault()?["report_id"]?.GetValue<string>();
        if (!string.IsNullOrEmpty(wpReportId))
        {
            var res = await client.WpRequestAsync(HttpMethod.Get, "/reports", query: new Dictionary<string, string>
            {
                ["source"] = "1", ["report_id"] = wpReportId, ["page"] = "1", ["count"] = "100",
            });
            Console.WriteLine($"\nWhatsApp {wpReportId} numara bazında sonuç:");
            foreach (var r in res["wp"] as JsonArray ?? [])
            {
                var read = r?["is_read"]?.GetValue<bool>() == true ? " (okundu)" : "";
                Console.WriteLine($"  +{r?["country_code"]}{r?["phone"]}: {WpState(r?["state"])}{read}");
            }
        }
    }
}
