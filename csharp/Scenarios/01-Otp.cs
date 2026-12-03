// 01 - OTP / doğrulama kodu (SMS)
// Üyelik, giriş (2FA) ve şifre sıfırlama için tek kullanımlık kod gönderir.
//
// Kodu SİZ üretir ve SİZ doğrularsınız: API yalnızca SMS'i iletir.
// Üretilen kodu kendi veritabanınızda/önbelleğinizde kısa bir süreyle (ör. 3 dk) saklayın.
//
// Çalıştırma: dotnet run -- 01-otp
using System.Security.Cryptography;
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class Otp
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var code = RandomNumberGenerator.GetInt32(0, 1_000_000).ToString("D6");

        var response = await client.SmsPostAsync("/api/v1/otp", new JsonObject
        {
            ["sender"] = Env.Get("VATANSMS_SENDER"), // onaylı başlığınız, birebir aynı yazılmalı
            ["message_type"] = "turkce",             // mesajda Türkçe karakter var (ş, ı, ğ...)
            ["message"] = $"Doğrulama kodunuz: {code}. Bu kodu kimseyle paylaşmayın.",
            ["phones"] = new JsonArray(Helpers.NormalizePhone(Env.Get("TEST_PHONE"))),
            // OTP mesajlarına ret linki eklemeyin (add_cancel_link varsayılan: false)
        });

        Helpers.PrintJson("Yanıt", response);
        Console.WriteLine($"\nGönderilen kod: {code}  (rapor id: {response["id"]}, harcanan kredi: {response["amount"]})");
    }
}
