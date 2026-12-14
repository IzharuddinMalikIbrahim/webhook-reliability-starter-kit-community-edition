package reliahook

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"regexp"
	"strconv"
	"strings"
	"time"
)

var (
	timestampPattern = regexp.MustCompile(`(?:^|,)\s*t=(\d+)`)
	v1Pattern        = regexp.MustCompile(`(?:^|,)\s*v1=([a-fA-F0-9]{64})`)
	githubPattern    = regexp.MustCompile(`^sha256=([a-fA-F0-9]{64})$`)
	plainPattern     = regexp.MustCompile(`^[a-fA-F0-9]{64}$`)
)

// Sign builds a Stripe-style t=<timestamp>,v1=<hex hmac> signature.
func Sign(rawBody []byte, secret string, timestamp int64) string {
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(strconv.FormatInt(timestamp, 10)))
	mac.Write([]byte("."))
	mac.Write(rawBody)

	return fmt.Sprintf("t=%d,v1=%s", timestamp, hex.EncodeToString(mac.Sum(nil)))
}

// VerifySignature accepts t=...,v1=..., sha256=<hex>, or a plain hex digest.
func VerifySignature(rawBody []byte, secret, signature string, tolerance time.Duration, now time.Time) error {
	header := strings.TrimSpace(signature)

	if header == "" || secret == "" {
		return errors.New("missing webhook signature or secret")
	}

	var timestamp int64
	hasTimestamp := false

	if match := timestampPattern.FindStringSubmatch(header); match != nil {
		parsed, err := strconv.ParseInt(match[1], 10, 64)
		if err != nil {
			return errors.New("invalid webhook timestamp")
		}

		timestamp = parsed
		hasTimestamp = true
	}

	if hasTimestamp && absDuration(now.Sub(time.Unix(timestamp, 0))) > tolerance {
		return errors.New("webhook timestamp outside tolerance")
	}

	digests := extractDigests(header)

	if len(digests) == 0 {
		return errors.New("no supported webhook signature digest found")
	}

	signed := rawBody

	if hasTimestamp {
		signed = append([]byte(strconv.FormatInt(timestamp, 10)+"."), rawBody...)
	}

	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write(signed)
	expected := mac.Sum(nil)

	for _, digest := range digests {
		actual, err := hex.DecodeString(digest)
		if err != nil {
			continue
		}

		if hmac.Equal(actual, expected) {
			return nil
		}
	}

	return errors.New("invalid webhook signature")
}

func extractDigests(header string) []string {
	seen := map[string]bool{}
	var digests []string

	for _, match := range v1Pattern.FindAllStringSubmatch(header, -1) {
		digest := strings.ToLower(match[1])
		if !seen[digest] {
			seen[digest] = true
			digests = append(digests, digest)
		}
	}

	if match := githubPattern.FindStringSubmatch(header); match != nil {
		digest := strings.ToLower(match[1])
		if !seen[digest] {
			digests = append(digests, digest)
		}
	}

	if plainPattern.MatchString(header) {
		digest := strings.ToLower(header)
		if !seen[digest] {
			digests = append(digests, digest)
		}
	}

	return digests
}

func absDuration(duration time.Duration) time.Duration {
	if duration < 0 {
		return -duration
	}

	return duration
}
