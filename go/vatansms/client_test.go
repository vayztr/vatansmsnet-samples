package vatansms

import (
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"
)

// Gerçek API'ye istek atmaz; isteklerin doğru biçimde oluşturulduğunu doğrular.

func TestSMSPostSendsAPIKeyInBody(t *testing.T) {
	var got map[string]any
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		body, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(body, &got)
		if r.URL.Path != "/api/v1/otp" || r.Header.Get("X-Api-Key") != "" {
			t.Errorf("beklenmeyen istek: %s %v", r.URL.Path, r.Header)
		}
		_, _ = w.Write([]byte(`{"id":1,"code":200,"status":"success","amount":1}`))
	}))
	defer srv.Close()

	c := New("test-key", srv.URL)
	var res struct {
		ID int `json:"id"`
	}
	if err := c.SMSPost("/api/v1/otp", map[string]any{"sender": "BASLIK"}, &res); err != nil {
		t.Fatal(err)
	}
	if got["api_key"] != "test-key" || got["sender"] != "BASLIK" || res.ID != 1 {
		t.Fatalf("gövde hatalı: %v, yanıt: %v", got, res)
	}
}

func TestWPSendsAPIKeyInHeader(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-Api-Key") != "test-key" {
			t.Errorf("X-Api-Key eksik")
		}
		if r.URL.Query().Get("source") != "1" {
			t.Errorf("query eksik: %s", r.URL.RawQuery)
		}
		_, _ = w.Write([]byte(`{"wp":[{"state":3}],"status":200}`))
	}))
	defer srv.Close()

	var res struct {
		WP []struct {
			State int `json:"state"`
		} `json:"wp"`
	}
	err := New("test-key", srv.URL).WP(http.MethodGet, "/reports", map[string][]string{"source": {"1"}}, nil, &res)
	if err != nil || len(res.WP) != 1 || res.WP[0].State != 3 {
		t.Fatalf("err=%v res=%v", err, res)
	}
}

func TestLegacyErrorStatusIsError(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusBadRequest)
		_, _ = w.Write([]byte(`{"code":400,"status":"ERROR","description":"Invalid sender name"}`))
	}))
	defer srv.Close()

	err := New("k", srv.URL).SMSPost("/api/v1/otp", nil, nil)
	var apiErr *APIError
	if !errors.As(err, &apiErr) || apiErr.Error() != "HTTP 400: Invalid sender name" {
		t.Fatalf("beklenen hata gelmedi: %v", err)
	}
}

func TestHelpers(t *testing.T) {
	for _, in := range []string{"0 (555) 123 45 67", "+905551234567", "5551234567"} {
		if got, _ := NormalizePhone(in); got != "+905551234567" {
			t.Errorf("NormalizePhone(%q) = %q", in, got)
		}
	}
	ts := time.Date(2026, 12, 17, 10, 15, 0, 0, time.UTC)
	if got := SMSSendTime(ts); got != "2026-12-17 13:15:00" {
		t.Errorf("SMSSendTime = %q", got)
	}
	if got := WPSendDate(ts); got != "2026-12-17T13:15:00+03:00" {
		t.Errorf("WPSendDate = %q", got)
	}
}

func TestV1ErrorEnvelopeMessage(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnprocessableEntity)
		_, _ = w.Write([]byte(`{"success":false,"status":422,"message":"Validation failed.","errors":[{"field":"text","code":"REQUIRED","message":"text is required."}]}`))
	}))
	defer srv.Close()

	err := New("k", srv.URL).WP(http.MethodPost, "/api/v1/webchat/message/send", nil, map[string]any{}, nil)
	if err == nil || err.Error() != "HTTP 422: Validation failed. (text: text is required.)" {
		t.Fatalf("beklenmeyen hata: %v", err)
	}
	if got, _ := WANumber("0555 123 45 67"); got != "905551234567" {
		t.Fatalf("WANumber = %q", got)
	}
}
