// Kullanım: dotnet run -- <senaryo> [argümanlar]
//   dotnet run -- 00-check-setup
//   dotnet run -- 03b-whatsapp-campaign-with-file ./katalog.pdf
using VatanSmsSamples;
using VatanSmsSamples.Scenarios;

Env.Load();

var scenarios = new Dictionary<string, Func<VatanSmsClient, string[], Task>>
{
    ["00-check-setup"] = CheckSetup.RunAsync,
    ["01-otp"] = Otp.RunAsync,
    ["02a-whatsapp-order-notification"] = WhatsAppOrderNotification.RunAsync,
    ["02b-sms-appointment-reminder"] = SmsAppointmentReminder.RunAsync,
    ["03a-sms-campaign"] = SmsCampaign.RunAsync,
    ["03b-whatsapp-campaign-with-file"] = WhatsAppCampaignWithFile.RunAsync,
    ["04-whatsapp-inbox"] = WhatsAppInbox.RunAsync,
    ["05-reports-and-balance"] = ReportsAndBalance.RunAsync,
    ["06-whatsapp-sms-fallback"] = WhatsAppSmsFallback.RunAsync,
    ["07-whatsapp-device"] = WhatsAppDevice.RunAsync,
    ["08-blacklist"] = Blacklist.RunAsync,
    ["09-subusers"] = SubUsers.RunAsync,
};

if (args.Length == 0 || !scenarios.TryGetValue(args[0], out var scenario))
{
    Console.WriteLine("Kullanım: dotnet run -- <senaryo>\n\nSenaryolar:");
    foreach (var name in scenarios.Keys) Console.WriteLine($"  {name}");
    return 1;
}

try
{
    using var client = new VatanSmsClient();
    await scenario(client, args[1..]);
    return 0;
}
catch (ApiException e)
{
    Console.Error.WriteLine($"\nHATA: {e.Message}\n{e.Body}");
    return 1;
}
