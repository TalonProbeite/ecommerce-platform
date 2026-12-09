package repository

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"reflect"
	"strings"
	"testing"

	"github.com/meilisearch/meilisearch-go"

	"shop/search/internal/domain"
)

func TestMeiliRepoInitAppliesSettingsAndPrimaryKey(t *testing.T) {
	var settingsBody map[string]any
	var indexBody map[string]any

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")

		switch {
		case r.Method == http.MethodPatch && r.URL.Path == "/indexes/products/settings":
			if err := json.NewDecoder(r.Body).Decode(&settingsBody); err != nil {
				http.Error(w, err.Error(), http.StatusBadRequest)
				return
			}
			writeTaskResponse(w, 1)
		case r.Method == http.MethodPatch && r.URL.Path == "/indexes/products":
			if err := json.NewDecoder(r.Body).Decode(&indexBody); err != nil {
				http.Error(w, err.Error(), http.StatusBadRequest)
				return
			}
			writeTaskResponse(w, 2)
		case r.Method == http.MethodGet && strings.HasPrefix(r.URL.Path, "/tasks/"):
			_, _ = w.Write([]byte(`{"uid":1,"indexUid":"products","status":"succeeded","type":"indexUpdate"}`))
		default:
			http.NotFound(w, r)
		}
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	if err := NewMeiliRepo(client).Init(context.Background()); err != nil {
		t.Fatalf("Init() error = %v", err)
	}

	if got, want := settingsBody["searchableAttributes"], []any{"name"}; !reflect.DeepEqual(got, want) {
		t.Fatalf("searchableAttributes = %#v, want %#v", got, want)
	}
	if got, want := indexBody["primaryKey"], PrimaryKey; got != want {
		t.Fatalf("primaryKey = %#v, want %#v", got, want)
	}
}

func writeTaskResponse(w http.ResponseWriter, uid int64) {
	w.WriteHeader(http.StatusAccepted)
	_ = json.NewEncoder(w).Encode(map[string]any{
		"taskUid":    uid,
		"indexUid":   "products",
		"status":     "enqueued",
		"type":       "indexUpdate",
		"enqueuedAt": "2026-01-01T00:00:00Z",
	})
}

func TestMeiliRepoSearcherBuildsFiltersAndDecodesHits(t *testing.T) {
	var requestBody map[string]any

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodPost || r.URL.Path != "/indexes/products/search" {
			http.NotFound(w, r)
			return
		}

		body, err := io.ReadAll(r.Body)
		if err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}
		if err := json.Unmarshal(body, &requestBody); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{
			"hits": [{
				"id": "product-id",
				"name": "Drill",
				"category_id": "category-id",
				"store_id": "store-id",
				"price_per_hour": 1500,
				"deposit_amount": 5000,
				"available": true,
				"is_active": true,
				"created_at": 1700000000
			}],
			"page": 2,
			"hitsPerPage": 5,
			"totalPages": 3,
			"totalHits": 12,
			"processingTimeMs": 1,
			"query": "drill"
		}`))
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	repo := NewMeiliRepo(client)
	available := true
	priceMin := 100
	priceMax := 2000
	depositMax := 6000

	output, err := repo.Search(context.Background(), &domain.SearchFilter{
		Q:             "drill",
		CategoryID:    "category-id",
		StoreID:       "store-id",
		Available:     &available,
		Sort:          "price_per_hour",
		SortDirection: "desc",
		PriceMin:      &priceMin,
		PriceMax:      &priceMax,
		DepositMax:    &depositMax,
		Page:          2,
		PerPage:       5,
	})
	if err != nil {
		t.Fatalf("Search() error = %v", err)
	}

	wantFilters := []any{
		"(delete_at IS NULL OR delete_at NOT EXISTS)",
		"is_active = true",
		"price_per_hour >= 100",
		"price_per_hour <= 2000",
		"deposit_amount <= 6000",
		`category_id = "category-id"`,
		`store_id = "store-id"`,
		"available = true",
	}
	if got := requestBody["filter"]; !reflect.DeepEqual(got, wantFilters) {
		t.Fatalf("request filter = %#v, want %#v", got, wantFilters)
	}
	if got, want := requestBody["sort"], []any{"price_per_hour:desc"}; !reflect.DeepEqual(got, want) {
		t.Fatalf("request sort = %#v, want %#v", got, want)
	}
	if got, want := requestBody["q"], "drill"; got != want {
		t.Fatalf("request q = %#v, want %#v", got, want)
	}
	if got, want := requestBody["page"], float64(2); got != want {
		t.Fatalf("request page = %#v, want %#v", got, want)
	}
	if got, want := requestBody["hitsPerPage"], float64(5); got != want {
		t.Fatalf("request hitsPerPage = %#v, want %#v", got, want)
	}

	if output.Page != 2 || output.PerPage != 5 || output.TotalPages != 3 || output.TotalHits != 12 {
		t.Fatalf("output = %#v", output)
	}
	if len(output.Items) != 1 {
		t.Fatalf("items = %#v", output.Items)
	}
	if got, want := output.Items[0], (domain.Product{
		ID:         "product-id",
		Name:       "Drill",
		CategoryID: "category-id",
		StoreID:    "store-id",
		Price:      1500,
		Deposit:    5000,
		Available:  true,
		IsActive:   true,
		CreatedAt:  1700000000,
	}); got != want {
		t.Fatalf("item = %#v, want %#v", got, want)
	}
}

func TestMeiliRepoUpsertProductImageUpdatesOnlyTheMainImage(t *testing.T) {
	var requestBody []map[string]any

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodPut || r.URL.Path != "/indexes/products/documents" {
			http.NotFound(w, r)
			return
		}

		if err := json.NewDecoder(r.Body).Decode(&requestBody); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		writeTaskResponse(w, 1)
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	imageURL := "https://cdn.test/main.png"
	err := NewMeiliRepo(client).UpsertProductImage(context.Background(), domain.ProductImageUpsert{
		ID:           "product-id",
		MainImageURL: &imageURL,
	})
	if err != nil {
		t.Fatalf("UpsertProductImage() error = %v", err)
	}

	want := []map[string]any{{
		"id":             "product-id",
		"main_image_url": imageURL,
	}}
	if !reflect.DeepEqual(requestBody, want) {
		t.Fatalf("request body = %#v, want %#v", requestBody, want)
	}
}

func TestMeiliRepoSearcherDefaultsSortDirectionToAscending(t *testing.T) {
	var requestBody map[string]any

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if err := json.NewDecoder(r.Body).Decode(&requestBody); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"hits":[],"page":1,"hitsPerPage":20,"totalPages":0,"totalHits":0,"processingTimeMs":1,"query":""}`))
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	repo := NewMeiliRepo(client)

	_, err := repo.Search(context.Background(), &domain.SearchFilter{
		Q:       "",
		Sort:    "price_per_hour",
		Page:    1,
		PerPage: 20,
	})
	if err != nil {
		t.Fatalf("Search() error = %v", err)
	}

	if got, want := requestBody["sort"], []any{"price_per_hour:asc"}; !reflect.DeepEqual(got, want) {
		t.Fatalf("request sort = %#v, want %#v", got, want)
	}
}

func TestMeiliRepoSearcherIncludesZeroUpperBounds(t *testing.T) {
	var requestBody map[string]any

	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if err := json.NewDecoder(r.Body).Decode(&requestBody); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"hits":[],"page":1,"hitsPerPage":20,"totalPages":0,"totalHits":0,"processingTimeMs":1,"query":""}`))
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	repo := NewMeiliRepo(client)
	zero := 0

	_, err := repo.Search(context.Background(), &domain.SearchFilter{
		Q:          "drill",
		PriceMax:   &zero,
		DepositMax: &zero,
		Page:       1,
		PerPage:    20,
	})
	if err != nil {
		t.Fatalf("Search() error = %v", err)
	}

	for _, want := range []string{"price_per_hour <= 0", "deposit_amount <= 0"} {
		found := false
		for _, filter := range requestBody["filter"].([]any) {
			if filter == want {
				found = true
				break
			}
		}
		if !found {
			t.Fatalf("request filter = %#v, want to contain %q", requestBody["filter"], want)
		}
	}
}

func TestMeiliRepoSearcherReturnsErrorOnBackendFailure(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
		http.Error(w, "boom", http.StatusInternalServerError)
	}))
	t.Cleanup(server.Close)

	client := meilisearch.New(server.URL)
	t.Cleanup(client.Close)

	repo := NewMeiliRepo(client)

	if _, err := repo.Search(context.Background(), &domain.SearchFilter{Page: 1, PerPage: 20}); err == nil {
		t.Fatal("Search() error = nil, want error")
	}
}
