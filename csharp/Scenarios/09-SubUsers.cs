// 09 - Alt kullanıcı yönetimi (bayi, şube, departman hesapları)
//   POST   /api/v1/senders -> ana hesabın başlıkları (alt kullanıcıya verilecek başlık id'leri)
//   POST   /subuser        -> alt kullanıcı oluşturur (yanıt id döndürmez)
//   GET    /subuser        -> alt kullanıcıları listeler (yeni oluşturulanın id'si buradan bulunur)
//   GET    /subuser/:id    -> tek alt kullanıcı
//   PUT    /subuser/:id    -> günceller
//   DELETE /subuser/:id    -> siler; alt kullanıcıda kalan kredi ana hesaba iade edilir
//
// Önemli (ayrıntılar: docs/subusers.md):
//  - Tüm alanlar JSON gövdede gönderilir (query string kullanılmaz).
//  - sms_credit_limit / wp_credit_limit: ana hesabınızdan DÜŞÜLÜP alt kullanıcıya aktarılır.
//  - senders: ANA hesabın başlık id'leri (/api/v1/senders yanıtındaki "id").
//  - PUT tam güncellemedir: name, surname, username, phone, email her seferinde gönderilir;
//    senders listesi alt kullanıcının başlıklarını TAMAMEN değiştirir (boş liste = tüm başlıkları kaldırır).
//  - Yeni alt kullanıcının panel yetkileri kapalı başlar; yetkileri panelden verin.
//
// Bu örnek hesabınızda bir deneme alt kullanıcısı oluşturur ve sonunda siler.
//
// Çalıştırma: dotnet run -- 09-subusers
using System.Net.Http.Json;
using System.Security.Cryptography;
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class SubUsers
{
    private const int SmsCreditLimit = 0; // alt kullanıcıya aktarılacak SMS kredisi (ana hesaptan düşülür)
    private const int WpCreditLimit = 0;  // alt kullanıcıya aktarılacak WhatsApp kredisi (ana hesaptan düşülür)

    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // 1) Alt kullanıcıya verilecek başlığın id'sini bul (ana hesabın başlıkları)
        var senderName = Env.Get("VATANSMS_SENDER");
        var senders = (await client.SmsPostAsync("/api/v1/senders", new JsonObject()))["data"] as JsonArray ?? [];
        var sender = senders.FirstOrDefault(s => s?["sender"]?.GetValue<string>() == senderName)
                     ?? throw new InvalidOperationException($"\"{senderName}\" başlığı bulunamadı.");
        var senderId = sender["id"]!.GetValue<long>();

        // 2) Oluştur. Kullanıcı adı, telefon ve e-posta sistem genelinde benzersiz olmalıdır.
        var suffix = DateTimeOffset.UtcNow.ToUnixTimeMilliseconds().ToString()[^7..];
        var username = $"sube_{suffix}";
        var phone = $"+90500{suffix}"; // ülke koduyla
        var email = $"sube_{suffix}@example.com";
        var created = await client.WpPostJsonAsync("/subuser", new JsonObject
        {
            ["name"] = "Kadıköy",
            ["surname"] = "Şubesi",
            ["username"] = username,
            ["password"] = Convert.ToHexString(RandomNumberGenerator.GetBytes(4)) + "!7a", // panel giriş şifresi
            ["phone"] = phone,
            ["email"] = email,
            ["sms_credit_limit"] = SmsCreditLimit,
            ["wp_credit_limit"] = WpCreditLimit,
            ["senders"] = new JsonArray(senderId),
        });
        Console.WriteLine($"Oluşturma: {created["data"]}"); // "işlem başarılı"

        // 3) Yanıt id döndürmediği için listeden kullanıcı adıyla bul
        var users = (await client.WpRequestAsync(HttpMethod.Get, "/subuser"))["data"] as JsonArray ?? []; // yoksa null
        var mine = users.FirstOrDefault(u => u?["username"]?.GetValue<string>() == username)
                   ?? throw new InvalidOperationException("Oluşturulan alt kullanıcı listede bulunamadı.");
        var id = mine["id"]!.GetValue<long>();
        Console.WriteLine($"\nToplam {users.Count} alt kullanıcı. Yeni alt kullanıcının id'si: {id}");

        // 4) Tek alt kullanıcıyı getir
        var detail = await client.WpRequestAsync(HttpMethod.Get, $"/subuser/{id}");
        Helpers.PrintJson("Alt kullanıcı", detail["data"]); // sms_credit, wp_credit, sendername

        // 5) Güncelle: tüm alanları gönderin; senders'a korunacak başlıkların hepsini (ana hesap id'leri) yazın
        var updated = await client.WpRequestAsync(HttpMethod.Put, $"/subuser/{id}", JsonContent.Create(new JsonObject
        {
            ["name"] = "Kadıköy",
            ["surname"] = "Merkez Şubesi",
            ["username"] = username,
            ["phone"] = phone,
            ["email"] = email,
            ["senders"] = new JsonArray(senderId),
        }));
        Console.WriteLine($"\nGüncellendi: {updated["data"]?["surname"]}");

        // 6) Sil: alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir
        var removed = await client.WpRequestAsync(HttpMethod.Delete, $"/subuser/{id}");
        Console.WriteLine($"\n{removed["data"]}");
    }
}
