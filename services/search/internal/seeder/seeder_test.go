package seeder

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/meilisearch/meilisearch-go"

	"shop/search/internal/domain"
)

type fakeMeili struct {
	mu             sync.Mutex
	nextTask       int64
	settingsBodies [][]byte
	indexBodies    [][]byte
	documentBodies [][]byte
	failTasks      bool
}

func newFakeMeili(t *testing.T) (*fakeMeili, *httptest.Server) {
	t.Helper()

	fake := &fakeMeili{}
	server := httptest.NewServer(http.HandlerFunc(fake.handle))
	t.Cleanup(server.Close)

	return fake, server
}

func (f *fakeMeili) handle(w http.ResponseWriter, r *http.Request) {
	f.mu.Lock()
	defer f.mu.Unlock()

	w.Header().Set("Content-Type", "application/json")

	switch {
	case r.Method == http.MethodPatch && r.URL.Path == "/indexes/products/settings":
		body := readBody(w, r)
		f.settingsBodies = append(f.settingsBodies, body)
		f.writeTask(w)
	case r.Method == http.MethodPatch && r.URL.Path == "/indexes/products":
		body := readBody(w, r)
		f.indexBodies = append(f.indexBodies, body)
		f.writeTask(w)
	case r.Method == http.MethodPut && r.URL.Path == "/indexes/products/documents":
		body := readBody(w, r)
		f.documentBodies = append(f.documentBodies, body)
		f.writeTask(w)
	case r.Method == http.MethodGet && strings.HasPrefix(r.URL.Path, "/tasks/"):
		uid, err := strconv.ParseInt(strings.TrimPrefix(r.URL.Path, "/tasks/"), 10, 64)
		if err != nil {
			http.Error(w, "invalid task uid", http.StatusBadRequest)
			return
		}

		status := meilisearch.TaskStatusSucceeded
		message := ""
		if f.failTasks {
			status = meilisearch.TaskStatusFailed
			message = "fake task failure"
		}

		writeJSON(w, map[string]any{
			"uid":      uid,
			"taskUid":  uid,
			"indexUid": "products",
			"status":   status,
			"type":     "documentAdditionOrUpdate",
			"error":    map[string]any{"message": message},
		})
	default:
		http.NotFound(w, r)
	}
}

func (f *fakeMeili) writeTask(w http.ResponseWriter) {
	f.nextTask++
	w.WriteHeader(http.StatusAccepted)
	writeJSON(w, map[string]any{
		"taskUid":    f.nextTask,
		"indexUid":   "products",
		"status":     "enqueued",
		"type":       "documentAdditionOrUpdate",
		"enqueuedAt": "2026-01-01T00:00:00Z",
	})
}

func readBody(w http.ResponseWriter, r *http.Request) []byte {
	defer func() { _ = r.Body.Close() }()

	body, err := io.ReadAll(r.Body)
	if err != nil {
		http.Error(w, err.Error(), http.StatusBadRequest)
		return nil
	}

	return body
}

func writeJSON(w http.ResponseWriter, value any) {
	if err := json.NewEncoder(w).Encode(value); err != nil {
		http.Error(w, err.Error(), http.StatusInternalServerError)
	}
}

func TestSeederWritesDemoProductsAndSettings(t *testing.T) {
	fake, server := newFakeMeili(t)
	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	seed := New(client, "https://cdn.test/catalog")
	seed.now = func() time.Time { return time.Unix(1_700_000_000, 0) }

	count, err := seed.Run(context.Background())
	if err != nil {
		t.Fatalf("Run() error = %v", err)
	}
	if got, want := count, 216; got != want {
		t.Fatalf("Run() count = %d, want %d", got, want)
	}

	if len(fake.settingsBodies) != 1 {
		t.Fatalf("settings requests = %d, want 1", len(fake.settingsBodies))
	}
	if !strings.Contains(string(fake.settingsBodies[0]), `"is_active"`) {
		t.Fatalf("settings do not filter by is_active: %s", fake.settingsBodies[0])
	}
	if !strings.Contains(string(fake.settingsBodies[0]), `"price_per_hour"`) {
		t.Fatalf("settings do not expose price_per_hour: %s", fake.settingsBodies[0])
	}

	if len(fake.indexBodies) != 1 {
		t.Fatalf("index update requests = %d, want 1", len(fake.indexBodies))
	}
	if !strings.Contains(string(fake.indexBodies[0]), `"primaryKey":"id"`) {
		t.Fatalf("index primary key was not set: %s", fake.indexBodies[0])
	}

	if got, want := len(fake.documentBodies), 3; got != want {
		t.Fatalf("document requests = %d, want %d", got, want)
	}

	var documents []domain.Product
	for _, body := range fake.documentBodies {
		var batch []domain.Product
		if err := json.Unmarshal(body, &batch); err != nil {
			t.Fatalf("decode documents: %v", err)
		}
		documents = append(documents, batch...)
	}

	if got, want := len(documents), 216; got != want {
		t.Fatalf("documents = %d, want %d", got, want)
	}

	first := documents[0]
	if first.ID != "1ccf776d-6ab5-5de6-9dac-b044bb62c0d1" {
		t.Errorf("first document id = %q", first.ID)
	}
	if first.Name != "DEMO Камера Стандарт" {
		t.Errorf("first document name = %q", first.Name)
	}
	if first.Price != 18000 || first.Deposit != 40000 {
		t.Errorf("first document money = price %d deposit %d", first.Price, first.Deposit)
	}
	if !first.Available || !first.IsActive {
		t.Errorf("first document flags = available %v active %v", first.Available, first.IsActive)
	}
	if first.CreatedAt != 1_700_000_000 {
		t.Errorf("first document created_at = %d", first.CreatedAt)
	}

	namespace, ok := parseUUID(first.ID)
	if !ok {
		t.Fatalf("first document id is not a UUID: %q", first.ID)
	}
	imageID := uuid5WithNamespace(namespace, "demo-image/0")
	wantImageURL := "https://cdn.test/catalog/stores/" + first.StoreID + "/products/" + first.ID + "/" + imageID + ".png"
	if first.MainImageURL != wantImageURL {
		t.Errorf("first document main_image_url = %q, want %q", first.MainImageURL, wantImageURL)
	}
}

func TestSeederReturnsErrorWhenTaskFails(t *testing.T) {
	fake, server := newFakeMeili(t)
	fake.failTasks = true

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	if _, err := New(client, "").Run(context.Background()); err == nil {
		t.Fatal("Run() error = nil, want task failure")
	}
}
