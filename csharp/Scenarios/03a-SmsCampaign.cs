// 03a - Toplu duyuru / kampanya (SMS, herkese aynı mesaj, ret linkli)
// POST /api/v1/1toN
//
// Ticari içerikli (kampanya, reklam) mesajlarda:
//  - message_content_type: "ticari" gönderin. İYS izni olmayan numaralar gönderime otomatik olarak dahil edilmez.
//    Listedeki numaraların hiçbirinin izni yoksa "gönderilecek numara bulunamadı" hatası döner ve kredi harcanmaz.
//  - add_cancel_link: true ile mesaja ret linki eklenir. Linke tıklayan numara engellenir
//    ve sonraki gönderimlerinize dahil edilmez.
//    Ret linki için hesabınızda aktif "ret linki" paketi olmalıdır; yoksa "cancel link aktif değil" hatası döner.
//
// Çalıştırma: dotnet run -- 03a-sms-campaign
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class SmsCampaign
{
    private const bool AddCancelLink = true; // hesabınızda ret linki paketi yoksa false yapın

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // Kendi listenizden gelen numaralar. Aynı istekte çok sayıda numara gönderebilirsiniz.
        var recipients = new[] { Env.Get("TEST_PHONE") };

        var phones = new JsonArray();
        foreach (var p in recipients) phones.Add(Helpers.NormalizePhone(p));

        var response = await client.SmsPostAsync("/api/v1/1toN", new JsonObject
        {
            ["sender"] = Env.Get("VATANSMS_SENDER"),
            ["message_type"] = "turkce",
            ["message_content_type"] = "ticari",
            ["message"] = "Hafta sonuna özel tüm ürünlerde %20 indirim! Kod: HAFTASONU20",
            ["phones"] = phones,
            ["add_cancel_link"] = AddCancelLink,
            // ["send_time"] = "2026-12-20 10:00:00", // ileri tarihli gönderim (Türkiye saati)
        });

        Helpers.PrintJson("Yanıt", response);
        Console.WriteLine($"\nGeçerli numara: {response["numberCount"]}, harcanan kredi: {response["amount"]}, kalan kredi: {response["quantity"]}");
    }
}
