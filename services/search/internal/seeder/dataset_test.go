package seeder

import (
	"testing"
)

func TestDemoDatasetMatchesCatalogShape(t *testing.T) {
	dataset := NewDemoDataset().Make()

	if got, want := len(dataset.Stores), 3; got != want {
		t.Fatalf("stores count = %d, want %d", got, want)
	}
	if got, want := len(dataset.Categories), 9; got != want {
		t.Fatalf("categories count = %d, want %d", got, want)
	}
	if got, want := len(dataset.Products), 216; got != want {
		t.Fatalf("products count = %d, want %d", got, want)
	}

	if got, want := dataset.Stores[0].ID, "4122d059-3fc9-5cef-b48a-763053376266"; got != want {
		t.Errorf("first store id = %q, want %q", got, want)
	}
	if got, want := dataset.Categories[0].ID, "b5476072-3caa-52d8-89ee-613a75d59503"; got != want {
		t.Errorf("first category id = %q, want %q", got, want)
	}

	first := dataset.Products[0]
	if got, want := first.ID, "1ccf776d-6ab5-5de6-9dac-b044bb62c0d1"; got != want {
		t.Errorf("first product id = %q, want %q", got, want)
	}
	if got, want := first.Name, "DEMO Камера Стандарт"; got != want {
		t.Errorf("first product name = %q, want %q", got, want)
	}
	if got, want := first.Slug, "demo-photo-video-01"; got != want {
		t.Errorf("first product slug = %q, want %q", got, want)
	}
	if got, want := first.StoreID, dataset.Stores[0].ID; got != want {
		t.Errorf("first product store id = %q, want %q", got, want)
	}
	if got, want := first.CategoryID, dataset.Categories[0].ID; got != want {
		t.Errorf("first product category id = %q, want %q", got, want)
	}
	if got, want := first.PricePerHour, 18000; got != want {
		t.Errorf("first product price = %d, want %d", got, want)
	}
	if got, want := first.DepositAmount, 40000; got != want {
		t.Errorf("first product deposit = %d, want %d", got, want)
	}

	last := dataset.Products[len(dataset.Products)-1]
	if got, want := last.ID, "305af6ff-d5ec-54df-aba2-13060e8925ae"; got != want {
		t.Errorf("last product id = %q, want %q", got, want)
	}
	if got, want := last.Name, "DEMO Лазерный уровень Люкс"; got != want {
		t.Errorf("last product name = %q, want %q", got, want)
	}
	if got, want := last.PricePerHour, 5500; got != want {
		t.Errorf("last product price = %d, want %d", got, want)
	}
	if got, want := last.DepositAmount, 8000; got != want {
		t.Errorf("last product deposit = %d, want %d", got, want)
	}
}

func TestDemoDatasetIsDeterministicAndProductsAreUnique(t *testing.T) {
	first := NewDemoDataset().Make()
	second := NewDemoDataset().Make()

	if first.Products[0].ID != second.Products[0].ID {
		t.Fatalf("dataset is not deterministic: %q != %q", first.Products[0].ID, second.Products[0].ID)
	}

	seen := make(map[string]struct{}, len(first.Products))
	for _, product := range first.Products {
		if _, exists := seen[product.ID]; exists {
			t.Fatalf("duplicate product id %q", product.ID)
		}
		seen[product.ID] = struct{}{}
	}
}

func TestProductDocumentUsesSearchIndexShape(t *testing.T) {
	product := Product{
		ID:            "product-id",
		StoreID:       "store-id",
		CategoryID:    "category-id",
		Name:          "DEMO Drill",
		PricePerHour:  1500,
		DepositAmount: 5000,
		StockQuantity: 3,
		StockReserved: 1,
		IsActive:      true,
	}

	document := product.Document(1_700_000_000, DefaultMediaBaseURL)

	if document.ID != product.ID || document.Name != product.Name {
		t.Fatalf("document identity = %#v", document)
	}
	if document.CategoryID != product.CategoryID || document.StoreID != product.StoreID {
		t.Fatalf("document ownership = %#v", document)
	}
	if document.Price != product.PricePerHour || document.Deposit != product.DepositAmount {
		t.Fatalf("document money = %#v", document)
	}
	if !document.Available || !document.IsActive {
		t.Fatalf("document flags = %#v", document)
	}
	if document.CreatedAt != 1_700_000_000 {
		t.Fatalf("document created_at = %d", document.CreatedAt)
	}
}

func TestProductDocumentMarksSoldOutProductUnavailable(t *testing.T) {
	product := Product{StockQuantity: 2, StockReserved: 2}

	if product.Document(0, DefaultMediaBaseURL).Available {
		t.Fatal("expected product with no free stock to be unavailable")
	}
}
