package rabbitmq

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"

	"github.com/meilisearch/meilisearch-go"

	"shop/search/internal/infra/repository"
	"shop/shared/events"
	sharedrabbit "shop/shared/rabbitmq"
)

type meiliRequest struct {
	method string
	path   string
	body   []byte
}

func TestCatalogEventHandlersFeatureIndexesCatalogEvents(t *testing.T) {
	t.Parallel()

	var (
		requests []meiliRequest
		taskUID  int64
	)

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		body, err := io.ReadAll(r.Body)
		if err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		requests = append(requests, meiliRequest{
			method: r.Method,
			path:   r.URL.Path,
			body:   body,
		})

		taskUID++

		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusAccepted)
		_ = json.NewEncoder(w).Encode(map[string]any{
			"taskUid":    taskUID,
			"indexUid":   repository.IndexName,
			"status":     "enqueued",
			"type":       "documentAdditionOrUpdate",
			"enqueuedAt": "2026-01-01T00:00:00Z",
		})
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	handler := NewCatalogEventHandler(
		repository.NewMeiliRepo(client),
		slog.New(slog.NewTextHandler(io.Discard, nil)),
	)
	handlers := handler.Handlers()

	createdAt := time.Date(2026, 11, 20, 10, 0, 0, 123456000, time.UTC)

	dispatch(t, handlers, events.ProductCreatedEventKey, []byte(`{
		"event_id": "018f3c52-6b0e-7f5a-9c1d-2f3a4b5c6d7e",
		"schema_version": 1,
		"occurred_at": "2026-11-20T10:00:00.123456+00:00",
		"product_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
		"store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
		"category_id": "a1a2a3a4-b1b2-4c1c-8d1d-1e1f20212223",
		"name": "Drill",
		"price_per_hour": 1500,
		"deposit_amount": 5000,
		"is_active": true
	}`))
	dispatch(t, handlers, events.StockChangedEventKey, []byte(`{
		"product_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
		"store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
		"quantity": 5,
		"reserved": 2,
		"available": 3
	}`))
	dispatch(t, handlers, events.ProductDeletedEventKey, []byte(`{
		"product_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
		"store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f"
	}`))

	if len(requests) != 3 {
		t.Fatalf("meilisearch requests = %d, want 3", len(requests))
	}

	for _, request := range requests {
		if request.method != http.MethodPut {
			t.Fatalf("request method = %s, want %s", request.method, http.MethodPut)
		}
		if request.path != "/indexes/"+repository.IndexName+"/documents" {
			t.Fatalf("request path = %s", request.path)
		}
	}

	product := decodeSingleDocument(t, requests[0].body)
	assertDocumentField(t, product, "id", "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d")
	assertDocumentField(t, product, "name", "Drill")
	assertDocumentField(t, product, "price_per_hour", float64(1500))
	assertDocumentField(t, product, "deposit_amount", float64(5000))
	assertDocumentField(t, product, "is_active", true)
	assertDocumentField(t, product, "created_at", float64(createdAt.Unix()))

	stock := decodeSingleDocument(t, requests[1].body)
	assertDocumentField(t, stock, "id", "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d")
	assertDocumentField(t, stock, "available", true)

	tombstone := decodeSingleDocument(t, requests[2].body)
	assertDocumentField(t, tombstone, "id", "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d")
	if deleteAt, ok := tombstone["delete_at"].(float64); !ok || deleteAt <= 0 {
		t.Fatalf("delete_at = %#v, want a positive timestamp", tombstone["delete_at"])
	}
}

func dispatch(t *testing.T, handlers map[string]sharedrabbit.HandlerFunc, key string, body []byte) {
	t.Helper()

	handler, ok := handlers[key]
	if !ok {
		t.Fatalf("missing handler for %q", key)
	}

	if err := handler(context.Background(), body); err != nil {
		t.Fatalf("handler for %q returned error: %v", key, err)
	}
}

func decodeSingleDocument(t *testing.T, body []byte) map[string]any {
	t.Helper()

	var documents []map[string]any
	if err := json.Unmarshal(body, &documents); err != nil {
		t.Fatalf("decode meilisearch body: %v (%s)", err, body)
	}
	if len(documents) != 1 {
		t.Fatalf("documents = %#v, want exactly one", documents)
	}

	return documents[0]
}

func assertDocumentField(t *testing.T, document map[string]any, key string, want any) {
	t.Helper()

	if got := document[key]; got != want {
		t.Fatalf("document[%q] = %#v, want %#v (document: %#v)", key, got, want, document)
	}
}
