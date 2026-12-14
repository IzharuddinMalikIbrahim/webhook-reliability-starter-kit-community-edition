package reliahook

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"strconv"
	"strings"
	"time"
)

var (
	// ErrInvalidSignature is returned when the signature cannot be verified.
	ErrInvalidSignature = errors.New("invalid webhook signature")
	// ErrInvalidPayload is returned when the body is not a JSON object.
	ErrInvalidPayload = errors.New("webhook body must be a JSON object")
)

// Event is the normalized inbound webhook event.
type Event struct {
	Type           string
	IdempotencyKey string
	DeliveryID     string
	Attempt        int
	Replay         bool
	Timestamp      int64
	Payload        map[string]any
	Headers        map[string]string
}

// HandlerFunc processes a verified event.
type HandlerFunc func(event Event) error

// Handler verifies signatures, enforces idempotency, and dispatches events.
type Handler struct {
	Secret         string
	Store          IdempotencyStore
	Tolerance      time.Duration
	IdempotencyTTL time.Duration
	handlers       map[string][]HandlerFunc
	Now            func() time.Time
}

// NewHandler builds a handler with sensible defaults (300s tolerance, 24h idempotency TTL).
func NewHandler(secret string, store IdempotencyStore) *Handler {
	return &Handler{
		Secret:         secret,
		Store:          store,
		Tolerance:      300 * time.Second,
		IdempotencyTTL: 24 * time.Hour,
		handlers:       make(map[string][]HandlerFunc),
		Now:            time.Now,
	}
}

// On registers a handler for a specific event type.
func (h *Handler) On(eventType string, handler HandlerFunc) *Handler {
	h.handlers[eventType] = append(h.handlers[eventType], handler)

	return h
}

// OnAny registers a catch-all handler.
func (h *Handler) OnAny(handler HandlerFunc) *Handler {
	return h.On("*", handler)
}

// HandleRequest verifies, parses, deduplicates, and dispatches an HTTP request.
// It returns http.StatusAccepted for new events and http.StatusOK for duplicates.
func (h *Handler) HandleRequest(request *http.Request) (int, Event, error) {
	rawBody, err := readBody(request)
	if err != nil {
		return http.StatusBadRequest, Event{}, err
	}

	return h.Handle(rawBody, normalizeHeaders(request.Header))
}

// Handle verifies, parses, deduplicates, and dispatches a raw body and header map.
func (h *Handler) Handle(rawBody []byte, headers map[string]string) (int, Event, error) {
	headers = normalizeHeadersMap(headers)
	now := h.now()

	if err := VerifySignature(rawBody, h.Secret, headers["x-webhook-signature"], h.Tolerance, now); err != nil {
		return http.StatusUnauthorized, Event{}, ErrInvalidSignature
	}

	payload := map[string]any{}

	if err := json.Unmarshal(rawBody, &payload); err != nil {
		return http.StatusBadRequest, Event{}, ErrInvalidPayload
	}

	event := Event{
		Type:           resolveEventType(headers, payload),
		IdempotencyKey: resolveIdempotencyKey(headers, payload),
		DeliveryID:     headers["x-webhook-delivery"],
		Attempt:        atoi(headers["x-webhook-attempt"]),
		Replay:         atoi(headers["x-webhook-replay"]) > 0,
		Timestamp:      now.Unix(),
		Payload:        payload,
		Headers:        headers,
	}

	fresh, err := h.Store.RememberIfNew(event.IdempotencyKey, now.Add(h.IdempotencyTTL))

	if err != nil {
		return http.StatusInternalServerError, event, err
	}

	if !fresh {
		return http.StatusOK, event, nil
	}

	handlers := append([]HandlerFunc{}, h.handlers[event.Type]...)
	handlers = append(handlers, h.handlers["*"]...)

	for _, handler := range handlers {
		if err := handler(event); err != nil {
			return http.StatusInternalServerError, event, err
		}
	}

	return http.StatusAccepted, event, nil
}

// Middleware wraps an http.Handler and writes a JSON acknowledgement.
func (h *Handler) Middleware(next http.Handler) http.Handler {
	return http.HandlerFunc(func(writer http.ResponseWriter, request *http.Request) {
		status, event, err := h.HandleRequest(request)
		writer.Header().Set("Content-Type", "application/json")
		writer.WriteHeader(status)

		body := map[string]any{"received": err == nil, "duplicate": status == http.StatusOK, "event_id": event.IdempotencyKey}

		if err != nil {
			body["error"] = err.Error()
		}

		_ = json.NewEncoder(writer).Encode(body)
	})
}

func (h *Handler) now() time.Time {
	if h.Now != nil {
		return h.Now()
	}

	return time.Now()
}

func readBody(request *http.Request) ([]byte, error) {
	defer request.Body.Close()

	return io.ReadAll(request.Body)
}

func normalizeHeaders(headers http.Header) map[string]string {
	normalized := make(map[string]string, len(headers))

	for name, values := range headers {
		normalized[strings.ToLower(name)] = strings.Join(values, ", ")
	}

	return normalized
}

func normalizeHeadersMap(headers map[string]string) map[string]string {
	normalized := make(map[string]string, len(headers))

	for name, value := range headers {
		normalized[strings.ToLower(name)] = value
	}

	return normalized
}

func resolveEventType(headers map[string]string, payload map[string]any) string {
	candidates := []any{headers["x-webhook-event"], headers["x-event-type"], payload["type"], payload["event"]}

	for _, candidate := range candidates {
		if value, ok := candidate.(string); ok && strings.TrimSpace(value) != "" {
			return strings.TrimSpace(value)
		}
	}

	return "webhook.received"
}

func resolveIdempotencyKey(headers map[string]string, payload map[string]any) string {
	for _, header := range []string{"idempotency-key", "x-webhook-idempotency-key", "x-event-id", "x-webhook-id", "x-webhook-delivery"} {
		if value := headers[header]; strings.TrimSpace(value) != "" {
			return strings.TrimSpace(value)
		}
	}

	for _, key := range []string{"id", "event_id", "eventId", "idempotency_key"} {
		if value, ok := payload[key]; ok {
			if text, ok := value.(string); ok && text != "" {
				return text
			}
		}
	}

	encoded, err := json.Marshal(payload)

	if err != nil {
		encoded = []byte("{}")
	}

	digest := sha256.Sum256(encoded)

	return "hash_" + hex.EncodeToString(digest[:])
}

func atoi(value string) int {
	parsed, err := strconv.Atoi(strings.TrimSpace(value))

	if err != nil {
		return 0
	}

	return parsed
}
