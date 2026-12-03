// Package vatansms, VatanSMS.Net API için küçük ve bağımlılıksız bir istemcidir.
//
// Kimlik doğrulama farkı bu paketin içinde çözülür:
//   - SMS uçları (/api/v1/*): api_key istek gövdesinde gönderilir (SMSPost).
//   - WhatsApp ve diğer uçlar: X-Api-Key header'ında gönderilir (WP, WPMultipart).
package vatansms

import (
	"bufio"
	"bytes"
	"encoding/json"
	"fmt"
	"io"
	"mime/multipart"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

// Client, VatanSMS.Net API istemcisidir.
type Client struct {
	APIKey  string
	BaseURL string
	HTTP    *http.Client
}

// New, verilen anahtarla bir istemci oluşturur. baseURL boşsa https://api.vatansms.net kullanılır.
func New(apiKey, baseURL string) *Client {
	if baseURL == "" {
		baseURL = "https://api.vatansms.net"
	}
	return &Client{
		APIKey:  apiKey,
		BaseURL: strings.TrimRight(baseURL, "/"),
		HTTP:    &http.Client{Timeout: 30 * time.Second},
	}
}

// FromEnv, repo kökündeki .env dosyasını yükler ve VATANSMS_API_KEY / VATANSMS_BASE_URL ile istemci oluşturur.
func FromEnv() *Client {
	LoadEnv()
	return New(MustEnv("VATANSMS_API_KEY"), os.Getenv("VATANSMS_BASE_URL"))
}

// APIError, 2xx olmayan veya "status": "ERROR" dönen yanıtlar için döner.
type APIError struct {
	Status int
	Body   any
	Raw    string
}

func (e *APIError) Error() string {
	return fmt.Sprintf("HTTP %d: %s", e.Status, extractMessage(e.Body, e.Raw))
}

// Uçlar farklı hata gövdeleri döner (bkz. docs/errors.md). Okunabilir mesajı çıkarır.
func extractMessage(body any, raw string) string {
	if m, ok := body.(map[string]any); ok {
		// v1 uçları (WhatsApp Business, Web Chat, Instagram): {message, errors: [{field, code, message}]}
		if errs, ok := m["errors"].([]any); ok && len(errs) > 0 {
			details := make([]string, 0, len(errs))
			for _, e := range errs {
				em, _ := e.(map[string]any)
				d := fmt.Sprint(em["message"])
				if f, ok := em["field"].(string); ok && f != "" {
					d = f + ": " + d
				}
				details = append(details, d)
			}
			msg, _ := m["message"].(string)
			return fmt.Sprintf("%s (%s)", msg, strings.Join(details, "; "))
		}
		for _, k := range []string{"description", "message", "data"} {
			if s, ok := m[k].(string); ok && s != "" {
				return s
			}
		}
	}
	text := strings.TrimSpace(raw)
	if strings.HasPrefix(text, "<") {
		return "JSON olmayan yanıt (HTML); servis geçici olarak erişilemiyor olabilir, biraz sonra tekrar deneyin"
	}
	if r := []rune(text); len(r) > 200 {
		return string(r[:200]) + "…"
	}
	return text
}

// SMSPost, SMS uçlarına istek atar: api_key gövdeye eklenir (header yeterli değildir).
func (c *Client) SMSPost(path string, payload map[string]any, out any) error {
	body := map[string]any{"api_key": c.APIKey}
	for k, v := range payload {
		body[k] = v
	}
	data, err := json.Marshal(body)
	if err != nil {
		return err
	}
	req, err := http.NewRequest(http.MethodPost, c.BaseURL+path, bytes.NewReader(data))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")
	return c.do(req, out)
}

// WP, WhatsApp ve diğer uçlara istek atar: anahtar X-Api-Key header'ında gönderilir.
// payload nil değilse JSON gövde olarak gönderilir; query nil değilse URL'ye eklenir.
func (c *Client) WP(method, path string, query url.Values, payload any, out any) error {
	u := c.BaseURL + path
	if len(query) > 0 {
		u += "?" + query.Encode()
	}
	var body io.Reader
	if payload != nil {
		data, err := json.Marshal(payload)
		if err != nil {
			return err
		}
		body = bytes.NewReader(data)
	}
	req, err := http.NewRequest(method, u, body)
	if err != nil {
		return err
	}
	if payload != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	req.Header.Set("X-Api-Key", c.APIKey)
	return c.do(req, out)
}

// WPMultipart, multipart/form-data istek atar (ör. dosyalı WhatsApp önizlemesi).
// files: form alan adı -> yerel dosya yolu.
func (c *Client) WPMultipart(path string, fields map[string]string, files map[string]string, out any) error {
	var buf bytes.Buffer
	w := multipart.NewWriter(&buf)
	for k, v := range fields {
		if err := w.WriteField(k, v); err != nil {
			return err
		}
	}
	for field, filePath := range files {
		data, err := os.ReadFile(filePath)
		if err != nil {
			return err
		}
		part, err := w.CreateFormFile(field, filepath.Base(filePath))
		if err != nil {
			return err
		}
		if _, err := part.Write(data); err != nil {
			return err
		}
	}
	if err := w.Close(); err != nil {
		return err
	}
	req, err := http.NewRequest(http.MethodPost, c.BaseURL+path, &buf)
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", w.FormDataContentType())
	req.Header.Set("X-Api-Key", c.APIKey)
	return c.do(req, out)
}

// Download, ikili (binary) yanıt döndüren uçlar içindir (ör. medya indirme).
func (c *Client) Download(path string) ([]byte, string, error) {
	req, err := http.NewRequest(http.MethodGet, c.BaseURL+path, nil)
	if err != nil {
		return nil, "", err
	}
	req.Header.Set("X-Api-Key", c.APIKey)
	res, err := c.HTTP.Do(req)
	if err != nil {
		return nil, "", err
	}
	defer res.Body.Close()
	data, err := io.ReadAll(res.Body)
	if err != nil {
		return nil, "", err
	}
	if res.StatusCode < 200 || res.StatusCode > 299 {
		return nil, "", &APIError{Status: res.StatusCode, Raw: string(data)}
	}
	return data, res.Header.Get("Content-Type"), nil
}

func (c *Client) do(req *http.Request, out any) error {
	req.Header.Set("Accept", "application/json")
	res, err := c.HTTP.Do(req)
	if err != nil {
		return err
	}
	defer res.Body.Close()
	raw, err := io.ReadAll(res.Body)
	if err != nil {
		return err
	}

	var generic any
	_ = json.Unmarshal(raw, &generic)

	// SMS uçları hata durumunda "status": "ERROR" alanını döner.
	isLegacyError := false
	if m, ok := generic.(map[string]any); ok {
		if s, ok := m["status"].(string); ok && s == "ERROR" {
			isLegacyError = true
		}
	}
	if res.StatusCode < 200 || res.StatusCode > 299 || isLegacyError {
		return &APIError{Status: res.StatusCode, Body: generic, Raw: string(raw)}
	}
	if out != nil && len(raw) > 0 {
		return json.Unmarshal(raw, out)
	}
	return nil
}

// ---------------------------------------------------------------------------
// Yardımcılar (bkz. docs/formats.md)
// ---------------------------------------------------------------------------

var nonDigits = regexp.MustCompile(`\D`)

// NormalizePhone, Türkiye numarasını E.164 biçimine çevirir: "0555 123 45 67" -> "+905551234567".
func NormalizePhone(phone string) (string, error) {
	digits := nonDigits.ReplaceAllString(phone, "")
	if len(digits) < 10 {
		return "", fmt.Errorf("geçersiz numara: %s", phone)
	}
	return "+90" + digits[len(digits)-10:], nil
}

// WANumber, WhatsApp Business numara biçimidir: ülke kodu + numara, "+" olmadan ("905551234567").
func WANumber(phone string) (string, error) {
	p, err := NormalizePhone(phone)
	if err != nil {
		return "", err
	}
	return p[1:], nil
}

// Türkiye yaz/kış saati uygulamaz: sabit UTC+3.
var istanbul = time.FixedZone("Europe/Istanbul", 3*60*60)

// SMSSendTime, SMS send_time biçimidir: "YYYY-MM-DD HH:mm:ss" (Türkiye saati).
func SMSSendTime(t time.Time) string {
	return t.In(istanbul).Format("2006-01-02 15:04:05")
}

// WPSendDate, WhatsApp send_date biçimidir: RFC 3339, saat dilimiyle ("YYYY-MM-DDTHH:mm:ss+03:00").
func WPSendDate(t time.Time) string {
	return t.In(istanbul).Format(time.RFC3339)
}

// ---------------------------------------------------------------------------
// .env (repo kökündeki .env dosyası tüm diller için ortaktır)
// ---------------------------------------------------------------------------

var envLine = regexp.MustCompile(`^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$`)

// LoadEnv, çalışma dizininden yukarı doğru ilk .env.example dosyasının bulunduğu klasördeki .env'i yükler.
// Zaten tanımlı ortam değişkenlerinin üzerine yazmaz.
func LoadEnv() {
	dir, err := os.Getwd()
	if err != nil {
		return
	}
	for {
		if _, err := os.Stat(filepath.Join(dir, ".env.example")); err == nil {
			break
		}
		parent := filepath.Dir(dir)
		if parent == dir {
			return
		}
		dir = parent
	}
	f, err := os.Open(filepath.Join(dir, ".env"))
	if err != nil {
		return
	}
	defer f.Close()
	s := bufio.NewScanner(f)
	for s.Scan() {
		m := envLine.FindStringSubmatch(s.Text())
		if m == nil {
			continue
		}
		if _, exists := os.LookupEnv(m[1]); !exists {
			os.Setenv(m[1], strings.Trim(m[2], `"'`))
		}
	}
}

// MustEnv, değişken tanımlı değilse programı açıklayıcı bir mesajla sonlandırır.
func MustEnv(name string) string {
	v := os.Getenv(name)
	if v == "" {
		fmt.Fprintf(os.Stderr, "HATA: %s tanımlı değil. .env.example dosyasını .env olarak kopyalayıp doldurun.\n", name)
		os.Exit(1)
	}
	return v
}

// PrintJSON, değeri girintili JSON olarak yazdırır.
func PrintJSON(label string, v any) {
	data, _ := json.MarshalIndent(v, "", "  ")
	fmt.Printf("\n%s:\n%s\n", label, data)
}

// Run, örnek programları için ortak hata yakalayıcıdır.
func Run(main func() error) {
	if err := main(); err != nil {
		fmt.Fprintf(os.Stderr, "\nHATA: %v\n", err)
		if apiErr, ok := err.(*APIError); ok {
			if _, isJSON := apiErr.Body.(map[string]any); isJSON {
				fmt.Fprintln(os.Stderr, apiErr.Raw)
			}
		}
		os.Exit(1)
	}
}
