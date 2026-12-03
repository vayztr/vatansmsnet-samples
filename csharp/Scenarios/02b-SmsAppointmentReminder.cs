// 02b - Randevu hatırlatma (SMS, ileri tarihli) ve iptal
// 1) Randevudan 1 saat önce gidecek kişiye özel SMS'i planlar: POST /api/v1/NtoN
// 2) Randevu iptal edilirse planlanmış SMS'i iptal eder: POST /api/v1/cancel/future-sms
//    İptal edilen gönderimin kredisi hesabınıza iade edilir.
//
// Çalıştırma: dotnet run -- 02b-sms-appointment-reminder
using System.Text.Json.Nodes;

namespace VatanSmsSamples.Scenarios;

public static class SmsAppointmentReminder
{
    public static async Task RunAsync(VatanSmsClient client, string[] args)
    {
        // Örnek: yarın aynı saatteki randevu için 1 saat önce hatırlatma
        var appointment = DateTimeOffset.UtcNow.AddDays(1);
        var reminderAt = appointment.AddHours(-1);

        var scheduled = await client.SmsPostAsync("/api/v1/NtoN", new JsonObject
        {
            ["sender"] = Env.Get("VATANSMS_SENDER"),
            ["message_type"] = "turkce",
            ["message_content_type"] = "bilgi",
            ["send_time"] = Helpers.SmsSendTime(reminderAt), // "YYYY-MM-DD HH:mm:ss", Türkiye saati
            ["phones"] = new JsonArray(new JsonObject
            {
                ["phone"] = Helpers.NormalizePhone(Env.Get("TEST_PHONE")),
                ["message"] = $"Sayın Ayşe Hanım, {Helpers.SmsSendTime(appointment)[..16]} randevunuzu hatırlatırız.",
            }),
        });

        Helpers.PrintJson("Planlama yanıtı", scheduled);
        // Bu id'yi randevu kaydınızla birlikte saklayın; iptal için gerekir.
        var smsId = scheduled["id"]!.GetValue<long>();

        // --- Randevu iptal edildiğinde ---
        var cancelled = await client.SmsPostAsync("/api/v1/cancel/future-sms", new JsonObject { ["id"] = smsId });
        Helpers.PrintJson("İptal yanıtı", cancelled);
        // Not: Gönderim zamanı geçmiş bir SMS iptal edilemez ("cannot cancel past campaigns").
    }
}
