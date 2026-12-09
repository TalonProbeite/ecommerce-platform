package domain

import (
	"reflect"
	"testing"
)

func TestSearchFilterToMapIncludesOnlyExplicitValues(t *testing.T) {
	available := false
	priceMin := 100
	priceMax := 500
	depositMax := 1000

	filter := &SearchFilter{
		Available:     &available,
		Q:             "drill",
		CategoryID:    "category-id",
		StoreID:       "store-id",
		Sort:          "price_per_hour",
		SortDirection: "desc",
		PriceMin:      &priceMin,
		PriceMax:      &priceMax,
		DepositMax:    &depositMax,
		PerPage:       20,
		Page:          2,
	}

	got := filter.ToMap()
	want := map[string]any{
		"available":      false,
		"category_id":    "category-id",
		"store_id":       "store-id",
		"sort":           "price_per_hour",
		"sort_direction": "desc",
		"price_min":      100,
		"price_max":      500,
		"deposit_max":    1000,
		"per_page":       20,
		"page":           2,
	}

	if !reflect.DeepEqual(got, want) {
		t.Fatalf("ToMap() = %#v, want %#v", got, want)
	}
	if _, exists := got["q"]; exists {
		t.Fatal("ToMap() must not copy the query into filters")
	}
}

func TestSearchFilterToMapKeepsExplicitZeroValues(t *testing.T) {
	zero := 0

	got := (&SearchFilter{Q: "drill", DepositMax: &zero, PriceMax: &zero}).ToMap()

	if value, ok := got["deposit_max"]; !ok || value != 0 {
		t.Fatalf("ToMap() deposit_max = %#v, want 0", got["deposit_max"])
	}
	if value, ok := got["price_max"]; !ok || value != 0 {
		t.Fatalf("ToMap() price_max = %#v, want 0", got["price_max"])
	}
}

func TestSearchFilterToMapOmitsZeroValues(t *testing.T) {
	got := (&SearchFilter{Q: "drill"}).ToMap()

	if len(got) != 0 {
		t.Fatalf("ToMap() = %#v, want empty map", got)
	}
}

func TestSearchFilterNilToMapReturnsEmptyMap(t *testing.T) {
	var filter *SearchFilter

	got := filter.ToMap()

	if got == nil {
		t.Fatal("ToMap() = nil, want empty map")
	}
	if len(got) != 0 {
		t.Fatalf("ToMap() = %#v, want empty map", got)
	}
}
