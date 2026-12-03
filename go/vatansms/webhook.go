package vatansms

import (
	"crypto/hmac"
	"crypto/sha256"
	"crypto/subtle"
	"encoding/hex"
	"strconv"
	"time"
)

// VerifyChannelSecret, WhatsApp Business, Web Chat ve Instagram webhook'larını doğrular:
// X-Webhook-Secret header'ı, webhook'u kaydederken verdiğiniz secret ile aynı olmalıdır.
func VerifyChannelSecret(headerValue, secret string) bool {
	return secret != "" && subtle.ConstantTimeCompare([]byte(headerValue), []byte(secret)) == 1
}

// VerifyFlowSignature, Flow API kanalı callback'lerini doğrular:
// X-Signature = "sha256=" + hex(HMAC-SHA256(secret, X-Timestamp + "." + ham gövde)).
// maxSkew, X-Timestamp ile şimdiki zaman arasında kabul edilen en fazla farktır (ör. 5 dakika).
func VerifyFlowSignature(timestamp, signature string, rawBody []byte, secret string, now time.Time, maxSkew time.Duration) bool {
	ts, err := strconv.ParseInt(timestamp, 10, 64)
	if err != nil || secret == "" {
		return false
	}
	if diff := now.Sub(time.Unix(ts, 0)); diff > maxSkew || diff < -maxSkew {
		return false
	}
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(timestamp + "."))
	mac.Write(rawBody)
	expected := "sha256=" + hex.EncodeToString(mac.Sum(nil))
	return hmac.Equal([]byte(signature), []byte(expected))
}
