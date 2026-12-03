// 08 - Kara liste yönetimi (SMS)
// İYS çıkışlarını ve "beni listeden çıkarın" taleplerini kara listeye işler.
// Kara listedeki numaralara gönderim yapılmaz; gönderim yanıtında bu numaralar sayılmaz.
//   1) POST /api/v1/add/blacklist     -> numara ekler (tek numara)
//   2) POST /api/v1/blacklists        -> listeyi getirir (en fazla 10.000 kayıt)
//   3) POST /api/v1/delete/blacklist  -> numarayı listeden çıkarır
//
// Numara biçimi: ülke koduyla gönderin (+905551234567). "0555..." biçimi kabul edilmez.
// Kara liste API anahtarının ait olduğu kullanıcıya aittir; alt kullanıcıların listeleri ayrıdır.
//
// Çalıştırma: dotnet run -- 08-blacklist [numara]
// Varsayılan olarak uydurma bir numara (+905000000000) eklenir ve sonunda tekrar silinir.
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class Blacklist
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        var phone = Helpers.NormalizePhone(args.Length > 0 ? args[0] : "+905000000000"); // +90XXXXXXXXXX

        // 1) Ekle
        var added = await client.SmsPostAsync("/api/v1/add/blacklist", new JsonObject { ["phone"] = phone });
        Console.WriteLine(added["data"]); // "Girdiğiniz telefon numarası(...) başarıyla kara listenize eklendi."
        // Numara zaten listedeyse hata döner: "bu numara ile kayıtlı kayıt zaten bulunmaktadır"

        // 2) Listele. "phone" alanı ülke kodu olmadan sayı olarak, ülke kodu ayrı alanda döner.
        var entries = (await client.SmsPostAsync("/api/v1/blacklists", new JsonObject()))["data"] as JsonArray ?? [];
        Console.WriteLine($"\nKara listede {entries.Count} numara var. Son eklenenler:");
        foreach (var e in entries.Skip(Math.Max(0, entries.Count - 5)))
            Console.WriteLine($"  +{e?["country_code"]}{e?["phone"]} | {e?["created_at"]} | {e?["added_type"]}");
        var found = entries.Any(e => $"+{e?["country_code"]}{e?["phone"]}" == phone);
        Console.WriteLine($"{phone} listede: {(found ? "evet" : "hayır")}");

        // 3) Sil (numara ülke koduyla, birebir eşleşmeli)
        var removed = await client.SmsPostAsync("/api/v1/delete/blacklist", new JsonObject { ["phone"] = phone });
        Console.WriteLine($"\n{removed["data"]}");
        // Listede olmayan numara için hata döner: "veri/veriler bulunamadı"
    }
}
