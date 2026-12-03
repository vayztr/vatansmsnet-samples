// 11 - WhatsApp Business: serbest mesaj (24 saat penceresi içinde)
//   POST /api/v1/wabusiness/message/send -> metin, görsel, belge, video, konum veya butonlu mesaj
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//  - Serbest mesaj yalnızca müşterinin size son yazdığı andan itibaren 24 saat içinde gönderilebilir.
//    Pencere dışındaki mesajlar istek anında hata vermez; WhatsApp sonradan "failed" durumu bildirir
//    (message.status webhook'u, error_code 131047). Pencere dışında şablon kullanın (senaryo 10).
//  - to: ülke kodu + numara, "+" olmadan: 905551234567
//  - message_type: 1 metin, 2 görsel, 4 belge, 7 video, 9 konum, 10 butonlu/listeli mesaj
//
// Çalıştırma: dotnet run -- 11-wabusiness-message
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WaBusinessMessage
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var res = await client.WpPostJsonAsync("/api/v1/wabusiness/message/send", new JsonObject
        {
            ["phone_number_id"] = Env.Get("VATANSMS_WABA_PHONE_NUMBER_ID"),
            ["to"] = Helpers.WaNumber(Env.Get("TEST_PHONE")),
            ["message_type"] = 1,
            ["payload"] = new JsonObject
            {
                ["text_message"] = new JsonObject { ["message"] = "Merhaba, talebiniz alındı. Size en kısa sürede dönüş yapacağız." },
            },
            // Görsel:  message_type 2, payload: { image_message: { url: "https://.../urun.jpg", caption: "Yeni ürün" } }
            // Belge:   message_type 4, payload: { document_message: { url: "https://.../fatura.pdf", filename: "fatura.pdf" } }
            // Butonlu: message_type 10, payload: { interactive_buttons_message: {
            //            body_text: "Randevunuzu onaylıyor musunuz?",
            //            buttons: [{ id: "evet", title: "Evet" }, { id: "hayir", title: "Hayır" }] } }
        });

        Helpers.PrintJson("Yanıt", res);
        // message_id (wamid) ile teslim durumunu message.status webhook'undan takip edin (senaryo 15).
        Console.WriteLine($"\nmessage_id: {res["data"]?["message_id"]}");
    }
}
