package rabbitmq

import (
	"context"
	"errors"
	"io"
	"log/slog"
	"strings"
	"testing"
	"time"

	"shop/search/internal/domain"
	"shop/shared/events"
	sharedrabbit "shop/shared/rabbitmq"
)

type fakeIndexer struct {
	products []domain.ProductUpsert
	images   []domain.ProductImageUpsert
	stocks   []domain.StockUpsert
	deletes  []string
	err      error
}

func (f *fakeIndexer) UpsertProduct(_ context.Context, product *domain.ProductUpsert) error {
	f.products = append(f.products, *product)

	return f.err
}

func (f *fakeIndexer) UpsertProductImage(_ context.Context, image domain.ProductImageUpsert) error {
	f.images = append(f.images, image)

	return f.err
}

func (f *fakeIndexer) UpsertStock(_ context.Context, stock domain.StockUpsert) error {
	f.stocks = append(f.stocks, stock)

	return f.err
}

func (f *fakeIndexer) SoftDelete(_ context.Context, id string) error {
	f.deletes = append(f.deletes, id)

	return f.err
}

func newTestCatalogHandler(indexer domain.Indexer) *CatalogEventHandler {
	return NewCatalogEventHandler(indexer, slog.New(slog.NewTextHandler(io.Discard, nil)))
}

func TestCatalogEventHandler_HandlersCoverCatalogRoutingKeys(t *testing.T) {
	t.Parallel()

	handlers := newTestCatalogHandler(&fakeIndexer{}).Handlers()

	keys := []string{
		events.ProductCreatedEventKey,
		events.ProductUpdatedEventKey,
		events.ProductDeletedEventKey,
		events.ProductImageAddedKey,
		events.ProductImageUpdatedKey,
		events.CategoryCreatedEventKey,
		events.CategoryUpdatedEventKey,
		events.CategoryDeletedEventKey,
		events.StockChangedEventKey,
	}

	for _, key := range keys {
		if _, ok := handlers[key]; !ok {
			t.Fatalf("missing handler for routing key %q", key)
		}
	}
}

func TestCatalogEventHandler_ProductCreatedIndexesFullDocument(t *testing.T) {
	t.Parallel()

	indexer := &fakeIndexer{}
	handlers := newTestCatalogHandler(indexer).Handlers()
	occurredAt := time.Date(2026, 11, 20, 10, 0, 0, 123456000, time.UTC)

	body := []byte(`{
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
	}`)

	if err := handlers[events.ProductCreatedEventKey](context.Background(), body); err != nil {
		t.Fatalf("handler returned error: %v", err)
	}

	want := domain.ProductUpsert{
		ID:         "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
		Name:       "Drill",
		CategoryID: "a1a2a3a4-b1b2-4c1c-8d1d-1e1f20212223",
		StoreID:    "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
		Price:      1500,
		Deposit:    5000,
		IsActive:   true,
		CreatedAt:  occurredAt.Unix(),
	}

	if len(indexer.products) != 1 {
		t.Fatalf("upserted products = %d, want 1", len(indexer.products))
	}
	if indexer.products[0] != want {
		t.Fatalf("upserted product = %#v, want %#v", indexer.products[0], want)
	}
}

func TestCatalogEventHandler_ProductUpdatedKeepsCreatedAtUntouched(t *testing.T) {
	t.Parallel()

	indexer := &fakeIndexer{}
	handlers := newTestCatalogHandler(indexer).Handlers()

	body := []byte(`{
		"occurred_at": "2026-11-21T10:00:00.123456+00:00",
		"product_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
		"store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
		"category_id": "a1a2a3a4-b1b2-4c1c-8d1d-1e1f20212223",
		"name": "Drill Pro",
		"price_per_hour": 2000,
		"deposit_amount": 7000,
		"is_active": false
	}`)

	if err := handlers[events.ProductUpdatedEventKey](context.Background(), body); err != nil {
		t.Fatalf("handler returned error: %v", err)
	}

	if len(indexer.products) != 1 {
		t.Fatalf("upserted products = %d, want 1", len(indexer.products))
	}

	got := indexer.products[0]
	if got.CreatedAt != 0 {
		t.Fatalf("created_at = %d, want 0", got.CreatedAt)
	}
	if got.Name != "Drill Pro" || got.Price != 2000 || got.IsActive {
		t.Fatalf("upserted product = %#v", got)
	}
}

func TestCatalogEventHandler_StockChangedComputesAvailability(t *testing.T) {
	t.Parallel()

	tests := []struct {
		name      string
		body      string
		available bool
	}{
		{
			name:      "available when quantity exceeds reserved",
			body:      `{"product_id":"product-id","store_id":"store-id","quantity":10,"reserved":3,"available":7}`,
			available: true,
		},
		{
			name:      "unavailable when all units are reserved",
			body:      `{"product_id":"product-id","store_id":"store-id","quantity":3,"reserved":3,"available":0}`,
			available: false,
		},
		{
			name:      "unavailable when reserved exceeds quantity",
			body:      `{"product_id":"product-id","store_id":"store-id","quantity":2,"reserved":5,"available":-3}`,
			available: false,
		},
		{
			name:      "falls back to the precomputed available counter",
			body:      `{"product_id":"product-id","store_id":"store-id","available":4}`,
			available: true,
		},
	}

	for _, tc := range tests {
		t.Run(tc.name, func(t *testing.T) {
			t.Parallel()

			indexer := &fakeIndexer{}
			handlers := newTestCatalogHandler(indexer).Handlers()

			if err := handlers[events.StockChangedEventKey](context.Background(), []byte(tc.body)); err != nil {
				t.Fatalf("handler returned error: %v", err)
			}

			if len(indexer.stocks) != 1 {
				t.Fatalf("upserted stocks = %d, want 1", len(indexer.stocks))
			}
			if got, want := indexer.stocks[0], (domain.StockUpsert{ID: "product-id", Available: tc.available}); got != want {
				t.Fatalf("upserted stock = %#v, want %#v", got, want)
			}
		})
	}
}

func TestCatalogEventHandler_ProductDeletedSoftDeletesDocument(t *testing.T) {
	t.Parallel()

	indexer := &fakeIndexer{}
	handlers := newTestCatalogHandler(indexer).Handlers()

	body := []byte(`{"product_id":"product-id","store_id":"store-id"}`)

	if err := handlers[events.ProductDeletedEventKey](context.Background(), body); err != nil {
		t.Fatalf("handler returned error: %v", err)
	}

	if len(indexer.deletes) != 1 || indexer.deletes[0] != "product-id" {
		t.Fatalf("deleted ids = %#v, want [product-id]", indexer.deletes)
	}
}

func TestCatalogEventHandler_ProductImageEventsUpdateMainImage(t *testing.T) {
	t.Parallel()

	tests := []struct {
		name      string
		key       string
		body      string
		want      domain.ProductImageUpsert
		expectErr bool
	}{
		{
			name: "added image sets main image URL",
			key:  events.ProductImageAddedKey,
			body: `{"product_id":"product-id","image_id":"image-id","main_image_url":"https://cdn.test/main.png"}`,
			want: domain.ProductImageUpsert{
				ID:           "product-id",
				MainImageURL: stringPointer("https://cdn.test/main.png"),
			},
		},
		{
			name: "updated image clears missing main image",
			key:  events.ProductImageUpdatedKey,
			body: `{"product_id":"product-id","image_id":"image-id","main_image_url":null}`,
			want: domain.ProductImageUpsert{
				ID:           "product-id",
				MainImageURL: nil,
			},
		},
		{
			name:      "added image requires image id",
			key:       events.ProductImageAddedKey,
			body:      `{"product_id":"product-id","main_image_url":"https://cdn.test/main.png"}`,
			expectErr: true,
		},
	}

	for _, tc := range tests {
		t.Run(tc.name, func(t *testing.T) {
			t.Parallel()

			indexer := &fakeIndexer{}
			handlers := newTestCatalogHandler(indexer).Handlers()

			err := handlers[tc.key](context.Background(), []byte(tc.body))
			if tc.expectErr {
				if !errors.Is(err, sharedrabbit.ErrUnrecoverable) {
					t.Fatalf("handler error = %v, want ErrUnrecoverable", err)
				}

				return
			}
			if err != nil {
				t.Fatalf("handler returned error: %v", err)
			}

			if len(indexer.images) != 1 {
				t.Fatalf("upserted images = %d, want 1", len(indexer.images))
			}
			if got := indexer.images[0]; got.ID != tc.want.ID || !sameStringPointer(got.MainImageURL, tc.want.MainImageURL) {
				t.Fatalf("upserted image = %#v, want %#v", got, tc.want)
			}
		})
	}
}

func stringPointer(value string) *string {
	return &value
}

func sameStringPointer(a, b *string) bool {
	if a == nil || b == nil {
		return a == nil && b == nil
	}

	return *a == *b
}

func TestCatalogEventHandler_CategoryEventsHaveNoIndexSideEffects(t *testing.T) {
	t.Parallel()

	indexer := &fakeIndexer{}
	handlers := newTestCatalogHandler(indexer).Handlers()

	for _, key := range []string{
		events.CategoryCreatedEventKey,
		events.CategoryUpdatedEventKey,
		events.CategoryDeletedEventKey,
	} {
		body := []byte(`{"category_id":"category-id","store_id":"store-id","name":"Tools","slug":"tools"}`)

		if err := handlers[key](context.Background(), body); err != nil {
			t.Fatalf("handler for %q returned error: %v", key, err)
		}
	}

	if len(indexer.products) != 0 || len(indexer.stocks) != 0 || len(indexer.deletes) != 0 {
		t.Fatalf("category events changed the index: %#v", indexer)
	}
}

func TestCatalogEventHandler_InvalidPayloadIsUnrecoverable(t *testing.T) {
	t.Parallel()

	handlers := newTestCatalogHandler(&fakeIndexer{}).Handlers()

	for _, key := range []string{
		events.ProductCreatedEventKey,
		events.ProductUpdatedEventKey,
		events.ProductDeletedEventKey,
		events.ProductImageAddedKey,
		events.ProductImageUpdatedKey,
		events.CategoryCreatedEventKey,
		events.StockChangedEventKey,
	} {
		err := handlers[key](context.Background(), []byte("{not json"))

		if !errors.Is(err, sharedrabbit.ErrUnrecoverable) {
			t.Fatalf("handler for %q error = %v, want ErrUnrecoverable", key, err)
		}
	}
}

func TestCatalogEventHandler_MissingProductIDIsUnrecoverable(t *testing.T) {
	t.Parallel()

	handlers := newTestCatalogHandler(&fakeIndexer{}).Handlers()

	for _, key := range []string{
		events.ProductCreatedEventKey,
		events.ProductUpdatedEventKey,
		events.ProductDeletedEventKey,
		events.ProductImageAddedKey,
		events.ProductImageUpdatedKey,
		events.StockChangedEventKey,
	} {
		err := handlers[key](context.Background(), []byte(`{"name":"Drill"}`))

		if !errors.Is(err, sharedrabbit.ErrUnrecoverable) {
			t.Fatalf("handler for %q error = %v, want ErrUnrecoverable", key, err)
		}
		if !strings.Contains(err.Error(), "product_id") {
			t.Fatalf("handler for %q error = %v, want product_id mention", key, err)
		}
	}
}

func TestCatalogEventHandler_IndexerErrorsAreRetryable(t *testing.T) {
	t.Parallel()

	indexErr := errors.New("meilisearch unavailable")

	for _, tc := range []struct {
		name string
		key  string
		body string
	}{
		{
			name: "product upsert",
			key:  events.ProductCreatedEventKey,
			body: `{"product_id":"product-id","name":"Drill","is_active":true}`,
		},
		{
			name: "stock upsert",
			key:  events.StockChangedEventKey,
			body: `{"product_id":"product-id","quantity":1,"reserved":0}`,
		},
		{
			name: "product delete",
			key:  events.ProductDeletedEventKey,
			body: `{"product_id":"product-id"}`,
		},
		{
			name: "product image added",
			key:  events.ProductImageAddedKey,
			body: `{"product_id":"product-id","image_id":"image-id","main_image_url":"https://cdn.test/image.png"}`,
		},
		{
			name: "product image updated",
			key:  events.ProductImageUpdatedKey,
			body: `{"product_id":"product-id","image_id":"image-id","main_image_url":null}`,
		},
	} {
		t.Run(tc.name, func(t *testing.T) {
			t.Parallel()

			handlers := newTestCatalogHandler(&fakeIndexer{err: indexErr}).Handlers()

			err := handlers[tc.key](context.Background(), []byte(tc.body))
			if err == nil {
				t.Fatal("handler error = nil, want error")
			}
			if !errors.Is(err, indexErr) {
				t.Fatalf("handler error = %v, want %v", err, indexErr)
			}
			if errors.Is(err, sharedrabbit.ErrUnrecoverable) {
				t.Fatalf("handler error = %v, must be retryable", err)
			}
		})
	}
}
