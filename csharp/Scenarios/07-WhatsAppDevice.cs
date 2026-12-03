// 07 - WhatsApp cihaz bağlama ve kontrol (kendi paneli olan firmalar için)
//   connect: POST /wp/login/code     -> eşleştirme kodu ve regId alır
//            POST /wp/device/check   -> bağlantı tamamlanana kadar sorgular
//   list   : GET  /wp/device         -> bağlı cihazları listeler
//   logout : POST /wp/logout/:reg_id -> cihazın WhatsApp bağlantısını sonlandırır
//
// Önemli:
//  - Bağlantı, /wp/device/check yanıtında "is_connect": true görüldüğünde tamamlanır ve cihaz hesaba o anda
//    kaydedilir. Kod girildikten sonra bu ucu mutlaka çağırın; çağrılmazsa cihaz listede görünmez.
//  - Cihazı kaldırmak için /wp/logout/:reg_id kullanın. DELETE /wp/delete/:reg_id yalnızca kaydı siler,
//    telefondaki WhatsApp bağlantısını sonlandırmaz.
//  - Gelen mesajları almak (senaryo 04) için hesapta Gelen Mesajlar paketi cihaz BAĞLANMADAN ÖNCE aktif olmalıdır.
//  - Hesabın cihaz hakkı doluysa: "maksimum cihaz sayısına ulaşıldı, ..." hatası döner.
//
// Çalıştırma:
//   dotnet run -- 07-whatsapp-device connect 05551234567   # telefonu bağlar
//   dotnet run -- 07-whatsapp-device list
//   dotnet run -- 07-whatsapp-device logout <reg_id>
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class WhatsAppDevice
{
    private static readonly TimeSpan PollInterval = TimeSpan.FromSeconds(5);
    private static readonly TimeSpan MaxWait = TimeSpan.FromMinutes(3);

    public static Task RunAsync(VatanSmsClient client, string[] args) => args switch
    {
        ["connect", var phone] => ConnectAsync(client, phone),
        ["list"] => ListAsync(client),
        ["logout", var regId] => LogoutAsync(client, regId),
        _ => Usage(),
    };

    private static Task Usage()
    {
        Console.WriteLine("Kullanım: dotnet run -- 07-whatsapp-device connect <telefon> | list | logout <reg_id>");
        return Task.CompletedTask;
    }

    private static async Task ConnectAsync(VatanSmsClient client, string phoneArg)
    {
        var phone = Helpers.NormalizePhone(phoneArg); // ülke kodu zorunlu: +905551234567

        // 1) Eşleştirme kodu al
        var login = (await client.WpPostJsonAsync("/wp/login/code", new JsonObject { ["phone"] = phone }))["data"]!;
        var code = login["code"]!.GetValue<string>();
        var regId = login["regId"]!.GetValue<string>(); // dikkat: bu uçta alan adı "regId"
        Console.WriteLine($"\nEşleştirme kodu: {code}");
        Console.WriteLine("Telefonda: WhatsApp > Bağlı cihazlar > Cihaz bağla > \"Bunun yerine telefon numarasıyla bağla\"");
        Console.WriteLine("adımlarını izleyip bu kodu girin. Bağlantı bekleniyor...");

        // 2) Bağlantı tamamlanana kadar sorgula
        var deadline = DateTime.UtcNow + MaxWait;
        while (DateTime.UtcNow < deadline)
        {
            await Task.Delay(PollInterval);
            var check = (await client.WpPostJsonAsync("/wp/device/check", new JsonObject
            {
                ["reg_id"] = regId,
                ["phone"] = phone,
            }))["data"];
            if (check?["is_connect"]?.GetValue<bool>() == true)
            {
                Console.WriteLine($"\nBağlandı. reg_id: {regId}");
                Console.WriteLine("Bu değeri gönderimlerde kullanmak için .env dosyasına VATANSMS_REG_ID olarak yazın.");
                return;
            }
        }
        Console.WriteLine("\nSüre doldu, bağlantı tamamlanmadı. Yeni kod almak için komutu tekrar çalıştırın.");
    }

    private static async Task ListAsync(VatanSmsClient client)
    {
        var devices = (await client.WpRequestAsync(HttpMethod.Get, "/wp/device"))["data"] as JsonArray ?? [];
        if (devices.Count == 0) Console.WriteLine("Bağlı cihaz yok.");
        foreach (var d in devices)
        {
            var logout = d?["logout_date"]?.GetValue<string>() ?? "";
            var status = logout.Length > 0 ? $"bağlantı kopmuş ({logout})" : "bağlı";
            var name = d?["push_name"]?.GetValue<string>();
            Console.WriteLine($"reg_id: {d?["registration_id"]}  numara: {d?["device_number"]}  ad: {(string.IsNullOrEmpty(name) ? "-" : name)}  durum: {status}");
        }
    }

    private static async Task LogoutAsync(VatanSmsClient client, string regId)
    {
        var res = await client.WpRequestAsync(HttpMethod.Post, $"/wp/logout/{Uri.EscapeDataString(regId)}");
        Helpers.PrintJson("Yanıt", res);
        // data.is_loged true ise bağlantı sonlandırıldı; cihaz listede "bağlantı kopmuş" olarak görünür.
        var ok = res["data"] is JsonObject data && data["is_loged"]?.GetValue<bool>() == true;
        Console.WriteLine(ok ? "\nCihazın bağlantısı sonlandırıldı." : "\nBağlantı sonlandırılamadı.");
    }
}
