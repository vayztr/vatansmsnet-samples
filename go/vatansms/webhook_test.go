package vatansms

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"strconv"
	"testing"
	"time"
)

func sign(secret, ts string, body []byte) string {
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(ts + "."))
	mac.Write(body)
	return "sha256=" + hex.EncodeToString(mac.Sum(nil))
}

func TestVerifyFlowSignature(t *testing.T) {
	now := time.Unix(1_800_000_000, 0)
	body := []byte(`{"type":"text","contact_id":"k-1","text":"Merhaba"}`)
	ts := strconv.FormatInt(now.Unix(), 10)

	if !VerifyFlowSignature(ts, sign("s3cret", ts, body), body, "s3cret", now, 5*time.Minute) {
		t.Fatal("geçerli imza reddedildi")
	}
	if VerifyFlowSignature(ts, sign("baska", ts, body), body, "s3cret", now, 5*time.Minute) {
		t.Fatal("yanlış secret kabul edildi")
	}
	if VerifyFlowSignature(ts, sign("s3cret", ts, body), []byte(`{"x":1}`), "s3cret", now, 5*time.Minute) {
		t.Fatal("değiştirilmiş gövde kabul edildi")
	}
	old := strconv.FormatInt(now.Add(-10*time.Minute).Unix(), 10)
	if VerifyFlowSignature(old, sign("s3cret", old, body), body, "s3cret", now, 5*time.Minute) {
		t.Fatal("eski zaman damgası kabul edildi")
	}
}

func TestVerifyChannelSecret(t *testing.T) {
	if !VerifyChannelSecret("abc", "abc") || VerifyChannelSecret("abd", "abc") || VerifyChannelSecret("", "") {
		t.Fatal("secret karşılaştırması hatalı")
	}
}
