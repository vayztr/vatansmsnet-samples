// 14 - Flow (chatbot) API kanalı: kendi uygulamanızdaki kullanıcıları panelde kurduğunuz flow'lara bağlayın
//   setup <callback_url>  : PUT  /flow/api/config           -> bot yanıtlarının gönderileceği adresi kaydeder
//   send <contact> <metin>: POST /flow/api/messages         -> kullanıcının mesajını flow'a iletir
//   pause <contact>       : POST /flow/api/contacts/pause   -> botu bu kişi için susturur (temsilci devraldı)
//   resume <contact>      : POST /flow/api/contacts/resume  -> botu yeniden açar
//   status <c1,c2,...>    : GET  /flow/api/contacts/paused  -> bot bu kişiler için susturulmuş mu
//
// Nasıl çalışır: mesajı POST /flow/api/messages ile gönderirsiniz (202 döner); botun cevabı her zaman
// callback_url adresinize imzalı bir POST olarak gelir (alıcı örneği: senaryo 15).
// Ön koşul: aktif Flow paketi ve panelde yayınlanmış (active), API kanalına açık bir flow.
// Ayrıntılar: docs/flow-api.md
//
// Çalıştırma:
//   dotnet run -- 14-flow-api setup https://ornek.com/webhooks/flow
//   dotnet run -- 14-flow-api send kullanici-42 "Merhaba"
//   dotnet run -- 14-flow-api pause kullanici-42
//   dotnet run -- 14-flow-api resume kullanici-42
//   dotnet run -- 14-flow-api status kullanici-42,kullanici-43
using System.Net.Http.Json;
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class FlowApi
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        switch (args)
        {
            case ["setup", var callbackUrl]:
            {
                // callback_url: https olmalı ve herkese açık bir adrese çıkmalı.
                var res = await client.WpRequestAsync(HttpMethod.Put, "/flow/api/config",
                    JsonContent.Create(new JsonObject { ["callback_url"] = callbackUrl, ["is_active"] = true }));
                Helpers.PrintJson("Ayar", res["data"]);
                // secret yalnızca ilk kayıtta (veya rotate_secret: true ile) bir kez döner; kaydedin.
                if (res["data"]?["secret"] is not null)
                    Console.WriteLine("\nBu secret değerini .env dosyasına FLOW_CALLBACK_SECRET olarak yazın.");
                break;
            }
            case ["send", var contactId, .. var words] when words.Length > 0:
            {
                var res = await client.WpPostJsonAsync("/flow/api/messages", new JsonObject
                {
                    ["contact_id"] = contactId,            // sizin sisteminizdeki kullanıcı kimliği (A-Z a-z 0-9 _ . @ + -)
                    ["text"] = string.Join(' ', words),
                    ["message_id"] = Guid.NewGuid().ToString(), // aynı mesajı tekrar gönderirseniz 10 dk içinde çift işlenmez
                    // ["selection_id"] = "evet",          // kullanıcı bir butona/listeye tıkladıysa seçimin id'si
                    // ["variables"] = new JsonObject { ["musteri_no"] = "1234" }, // flow içinde kullanılacak değişkenler
                });
                Helpers.PrintJson("Yanıt", res["data"]); // {"accepted": true, "duplicate": false}
                Console.WriteLine("\nBotun cevabı callback_url adresinize gelecek (senaryo 15).");
                break;
            }
            case [("pause" or "resume") and var command, var contactId]:
            {
                var res = await client.WpPostJsonAsync($"/flow/api/contacts/{command}", new JsonObject { ["contact_id"] = contactId });
                Helpers.PrintJson("Durum", res["data"]); // {bot_paused, conversation_state, reason}
                break;
            }
            case ["status", var contactIds]:
            {
                var res = await client.WpRequestAsync(HttpMethod.Get, "/flow/api/contacts/paused",
                    query: new Dictionary<string, string> { ["contact_id"] = contactIds });
                Helpers.PrintJson("Bot susturulmuş mu", res["data"]); // {"kullanici-42": true, ...} (en fazla 100 kişi)
                break;
            }
            default:
                Console.WriteLine("Kullanım: dotnet run -- 14-flow-api setup <callback_url> | send <contact_id> <metin> | pause|resume <contact_id> | status <id,id>");
                break;
        }
    }
}
