package hookrelay

import (
	"sync"
	"time"
)

// IdempotencyStore records whether an event key has already been processed.
type IdempotencyStore interface {
	// RememberIfNew returns true when the key is new and was stored.
	RememberIfNew(key string, expiresAt time.Time) (bool, error)
}

// MemoryIdempotencyStore is a process-local store. Use Redis or a database
// implementation in multi-instance deployments.
type MemoryIdempotencyStore struct {
	mu      sync.Mutex
	entries map[string]time.Time
	ttl     time.Duration
}

func NewMemoryIdempotencyStore(ttl time.Duration) *MemoryIdempotencyStore {
	if ttl <= 0 {
		ttl = 24 * time.Hour
	}

	return &MemoryIdempotencyStore{
		entries: make(map[string]time.Time),
		ttl:     ttl,
	}
}

func (store *MemoryIdempotencyStore) RememberIfNew(key string, expiresAt time.Time) (bool, error) {
	store.mu.Lock()
	defer store.mu.Unlock()

	now := time.Now()

	for existing, expiry := range store.entries {
		if expiry.Before(now) {
			delete(store.entries, existing)
		}
	}

	if _, exists := store.entries[key]; exists {
		return false, nil
	}

	if expiresAt.Before(now) {
		expiresAt = now.Add(store.ttl)
	}

	store.entries[key] = expiresAt

	return true, nil
}
