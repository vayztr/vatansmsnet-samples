// VatanSMS.Net API için küçük istemci. .NET 8+, ek paket gerekmez.
using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;
using System.Text.Json.Nodes;
using System.Text.RegularExpressions;

namespace VatanSmsSamples;

public static class Env
{
    // Repo kökündeki .env dosyası tüm diller için ortaktır.
    public static void Load()
    {
        var dir = new DirectoryInfo(AppContext.BaseDirectory);
        while (dir != null && !File.Exists(Path.Combine(dir.FullName, ".env.example"))) dir = dir.Parent;
        var path = dir == null ? null : Path.Combine(dir.FullName, ".env");
        if (path == null || !File.Exists(path)) return;

        foreach (var line in File.ReadAllLines(path))
        {
            var m = Regex.Match(line, @"^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$");
            if (m.Success && Environment.GetEnvironmentVariable(m.Groups[1].Value) == null)
                Environment.SetEnvironmentVariable(m.Groups[1].Value, m.Groups[2].Value.Trim('"', '\''));
        }
    }

    public static string Get(string name, bool required = true)
    {
        var value = Environment.GetEnvironmentVariable(name) ?? "";
        if (required && value.Length == 0)
        {
            Console.Error.WriteLine($"HATA: {name} tanımlı değil. .env.example dosyasını .env olarak kopyalayıp doldurun.");
            Environment.Exit(1);
        }
        return value;
    }
}

public class ApiException(int status, JsonNode? body, string raw)
    : Exception($"HTTP {status}: {ExtractMessage(body, raw)}")
{
    public int Status { get; } = status;
    public string Body { get; } = raw;
    public bool IsJson { get; } = body is not null;

    // Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır.
    private static string ExtractMessage(JsonNode? body, string raw)
    {
        // v1 uçları (WhatsApp Business, Web Chat, Instagram): {message, errors: [{field, code, message}]}
        if (body is JsonObject env && env["errors"] is JsonArray errors && errors.Count > 0)
        {
            var details = string.Join("; ", errors.Select(e =>
                (e?["field"] is JsonValue f && f.TryGetValue<string>(out var field) && field.Length > 0 ? field + ": " : "")
                + e?["message"]));
            return $"{env["message"]} ({details})";
        }
        if (body is JsonObject obj)
            foreach (var key in new[] { "description", "message", "data" })
                if (obj[key] is JsonValue v && v.TryGetValue<string>(out var s) && s.Length > 0)
                    return s;
        var text = raw.Trim();
        if (text.StartsWith('<')) return "JSON olmayan yanıt (HTML); servis geçici olarak erişilemiyor olabilir, biraz sonra tekrar deneyin";
        return text.Length > 200 ? text[..200] + "…" : text;
    }
}

public sealed class VatanSmsClient : IDisposable
{
    private readonly HttpClient _http;
    private readonly string _apiKey;

    public VatanSmsClient(string? apiKey = null, string? baseUrl = null)
    {
        _apiKey = apiKey ?? Env.Get("VATANSMS_API_KEY");
        var url = baseUrl ?? Env.Get("VATANSMS_BASE_URL", required: false);
        _http = new HttpClient
        {
            BaseAddress = new Uri((url.Length > 0 ? url : "https://api.vatansms.net").TrimEnd('/') + "/"),
            Timeout = TimeSpan.FromSeconds(30),
        };
        _http.DefaultRequestHeaders.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
    }

    /// <summary>SMS API: api_key istek gövdesinde gönderilir (header yeterli değildir).</summary>
    public Task<JsonNode> SmsPostAsync(string path, JsonObject payload)
    {
        var body = new JsonObject { ["api_key"] = _apiKey };
        foreach (var (k, v) in payload) body[k] = v?.DeepClone();
        return SendAsync(new HttpRequestMessage(HttpMethod.Post, path.TrimStart('/'))
        {
            Content = JsonContent.Create(body),
        });
    }

    /// <summary>WhatsApp API: anahtar X-Api-Key header'ında gönderilir.</summary>
    public Task<JsonNode> WpRequestAsync(HttpMethod method, string path, HttpContent? content = null,
        IDictionary<string, string>? query = null)
    {
        var uri = path.TrimStart('/');
        if (query is { Count: > 0 })
            uri += "?" + string.Join("&", query.Select(q => $"{Uri.EscapeDataString(q.Key)}={Uri.EscapeDataString(q.Value)}"));
        var req = new HttpRequestMessage(method, uri) { Content = content };
        req.Headers.Add("X-Api-Key", _apiKey);
        return SendAsync(req);
    }

    public Task<JsonNode> WpPostJsonAsync(string path, JsonObject body) =>
        WpRequestAsync(HttpMethod.Post, path, JsonContent.Create(body));

    /// <summary>İkili (binary) yanıt döndüren uçlar için (ör. medya indirme).</summary>
    public async Task<(byte[] Bytes, string ContentType)> WpDownloadAsync(string path)
    {
        using var req = new HttpRequestMessage(HttpMethod.Get, path.TrimStart('/'));
        req.Headers.Add("X-Api-Key", _apiKey);
        using var res = await _http.SendAsync(req);
        if (!res.IsSuccessStatusCode)
        {
            var raw = await res.Content.ReadAsStringAsync();
            throw new ApiException((int)res.StatusCode, TryParse(raw), raw);
        }
        return (await res.Content.ReadAsByteArrayAsync(),
            res.Content.Headers.ContentType?.ToString() ?? "application/octet-stream");
    }

    private async Task<JsonNode> SendAsync(HttpRequestMessage req)
    {
        using (req)
        using (var res = await _http.SendAsync(req))
        {
            var raw = await res.Content.ReadAsStringAsync();
            var body = TryParse(raw);
            // SMS uçları hata durumunda "status": "ERROR" alanını döner.
            var isLegacyError = body is JsonObject o && o["status"] is JsonValue s
                                && s.TryGetValue<string>(out var str) && str == "ERROR";
            if (!res.IsSuccessStatusCode || isLegacyError)
                throw new ApiException((int)res.StatusCode, body, raw);
            return body ?? new JsonObject();
        }
    }

    private static JsonNode? TryParse(string raw)
    {
        try { return raw.Length > 0 ? JsonNode.Parse(raw) : null; }
        catch (JsonException) { return null; }
    }

    public void Dispose() => _http.Dispose();
}

public static class Helpers
{
    private static readonly TimeSpan TurkeyOffset = TimeSpan.FromHours(3); // Türkiye sabit UTC+3

    /// <summary>Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567"</summary>
    public static string NormalizePhone(string phone)
    {
        var digits = Regex.Replace(phone, @"\D", "");
        if (digits.Length < 10) throw new ArgumentException($"Geçersiz numara: {phone}");
        return "+90" + digits[^10..];
    }

    /// <summary>WhatsApp Business numara biçimi: ülke kodu + numara, "+" olmadan: "905551234567"</summary>
    public static string WaNumber(string phone) => NormalizePhone(phone)[1..];

    /// <summary>SMS send_time: "YYYY-MM-DD HH:mm:ss" (Türkiye saati)</summary>
    public static string SmsSendTime(DateTimeOffset date) =>
        date.ToOffset(TurkeyOffset).ToString("yyyy-MM-dd HH:mm:ss");

    /// <summary>WhatsApp send_date: RFC 3339, saat dilimiyle: "YYYY-MM-DDTHH:mm:ss+03:00"</summary>
    public static string WpSendDate(DateTimeOffset date) =>
        date.ToOffset(TurkeyOffset).ToString("yyyy-MM-dd'T'HH:mm:sszzz");

    private static readonly JsonSerializerOptions Pretty = new()
    {
        WriteIndented = true,
        Encoder = System.Text.Encodings.Web.JavaScriptEncoder.UnsafeRelaxedJsonEscaping,
    };

    public static void PrintJson(string label, JsonNode? value) =>
        Console.WriteLine($"\n{label}:\n{value?.ToJsonString(Pretty)}");
}
