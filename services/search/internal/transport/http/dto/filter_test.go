package dto

import (
	"errors"
	"testing"

	"shop/search/internal/domain"
)

func TestSearchRequestToFilterAppliesDefaults(t *testing.T) {
	filter, err := (&SearchRequest{Q: " drill "}).ToFilter()
	if err != nil {
		t.Fatalf("ToFilter() error = %v", err)
	}

	if filter.Q != "drill" {
		t.Errorf("Q = %q, want %q", filter.Q, "drill")
	}
	if filter.Page != defaultPage {
		t.Errorf("Page = %d, want %d", filter.Page, defaultPage)
	}
	if filter.PerPage != defaultPerPage {
		t.Errorf("PerPage = %d, want %d", filter.PerPage, defaultPerPage)
	}
	if filter.Available != nil {
		t.Errorf("Available = %v, want nil", filter.Available)
	}
}

func TestSearchRequestToFilterParsesAllFields(t *testing.T) {
	request := &SearchRequest{
		Q:             "  Drill  ",
		PriceMin:      "100",
		PriceMax:      "500",
		DepositMax:    "1000",
		CategoryID:    "  CATEGORY-ID  ",
		StoreID:       "  STORE-ID  ",
		Available:     "true",
		Sort:          " PRICE_PER_HOUR ",
		SortDirection: " DESC ",
		PerPage:       "50",
		Page:          "3",
	}

	filter, err := request.ToFilter()
	if err != nil {
		t.Fatalf("ToFilter() error = %v", err)
	}

	if filter.Q != "Drill" {
		t.Errorf("Q = %q", filter.Q)
	}
	if filter.PriceMin == nil || filter.PriceMax == nil || filter.DepositMax == nil {
		t.Fatalf("price filters are nil: %v/%v/%v", filter.PriceMin, filter.PriceMax, filter.DepositMax)
	}
	if *filter.PriceMin != 100 || *filter.PriceMax != 500 || *filter.DepositMax != 1000 {
		t.Errorf("price filters = %d/%d/%d", *filter.PriceMin, *filter.PriceMax, *filter.DepositMax)
	}
	if filter.CategoryID != "category-id" || filter.StoreID != "store-id" {
		t.Errorf("ids = %q/%q", filter.CategoryID, filter.StoreID)
	}
	if filter.Available == nil || !*filter.Available {
		t.Errorf("Available = %v, want true", filter.Available)
	}
	if filter.Sort != "price_per_hour" || filter.SortDirection != "desc" {
		t.Errorf("sort = %q/%q", filter.Sort, filter.SortDirection)
	}
	if filter.PerPage != 50 || filter.Page != 3 {
		t.Errorf("pagination = %d/%d", filter.PerPage, filter.Page)
	}
}

func TestSearchRequestToFilterKeepsExplicitZeroUpperBounds(t *testing.T) {
	filter, err := (&SearchRequest{Q: "drill", PriceMax: "0", DepositMax: "0"}).ToFilter()
	if err != nil {
		t.Fatalf("ToFilter() error = %v", err)
	}

	if filter.DepositMax == nil || *filter.DepositMax != 0 {
		t.Errorf("DepositMax = %v, want pointer to 0", filter.DepositMax)
	}
	if filter.PriceMax == nil || *filter.PriceMax != 0 {
		t.Errorf("PriceMax = %v, want pointer to 0", filter.PriceMax)
	}
	if filter.PriceMin != nil {
		t.Errorf("PriceMin = %v, want nil", filter.PriceMin)
	}
}

func TestSearchRequestToFilterDefaultsSortDirection(t *testing.T) {
	filter, err := (&SearchRequest{Sort: "price_per_hour"}).ToFilter()
	if err != nil {
		t.Fatalf("ToFilter() error = %v", err)
	}

	if filter.SortDirection != "asc" {
		t.Fatalf("SortDirection = %q, want asc", filter.SortDirection)
	}
}

func TestSearchRequestToFilterParsesFalseAvailability(t *testing.T) {
	filter, err := (&SearchRequest{Available: "false"}).ToFilter()
	if err != nil {
		t.Fatalf("ToFilter() error = %v", err)
	}

	if filter.Available == nil || *filter.Available {
		t.Fatalf("Available = %v, want false", filter.Available)
	}
}

func TestSearchRequestToFilterRejectsInvalidValues(t *testing.T) {
	tests := []struct {
		name    string
		request SearchRequest
	}{
		{name: "price_min", request: SearchRequest{PriceMin: "abc"}},
		{name: "price_max", request: SearchRequest{PriceMax: "abc"}},
		{name: "deposit_max", request: SearchRequest{DepositMax: "abc"}},
		{name: "per_page", request: SearchRequest{PerPage: "abc"}},
		{name: "page", request: SearchRequest{Page: "abc"}},
		{name: "available", request: SearchRequest{Available: "not-a-bool"}},
		{name: "price range", request: SearchRequest{PriceMin: "500", PriceMax: "100"}},
	}

	for _, test := range tests {
		t.Run(test.name, func(t *testing.T) {
			_, err := test.request.ToFilter()
			if !errors.Is(err, domain.ErrInvalidQuery) {
				t.Fatalf("ToFilter() error = %v, want ErrInvalidQuery", err)
			}
		})
	}
}
