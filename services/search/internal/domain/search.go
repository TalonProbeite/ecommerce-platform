package domain

type SearchFilter struct {
	Available     *bool
	Q             string `validate:"required,max=255"`
	CategoryID    string `validate:"omitempty,uuid"`
	StoreID       string `validate:"omitempty,uuid"`
	Sort          string `validate:"omitempty,oneof=price_per_hour"`
	SortDirection string `validate:"omitempty,oneof=asc desc"`
	PriceMin      int    `validate:"gte=0"`
	PriceMax      int    `validate:"gte=0"`
	DepositMax    int    `validate:"gte=0"`
	PerPage       int    `validate:"gte=1,lte=100"`
	Page          int    `validate:"gte=1"`
}

func (f *SearchFilter) ToMap() map[string]any {
	result := make(map[string]any)

	if f == nil {
		return result
	}

	if f.Available != nil {
		result["available"] = *f.Available
	}
	if f.CategoryID != "" {
		result["category_id"] = f.CategoryID
	}
	if f.StoreID != "" {
		result["store_id"] = f.StoreID
	}
	if f.Sort != "" {
		result["sort"] = f.Sort
	}
	if f.SortDirection != "" {
		result["sort_direction"] = f.SortDirection
	}
	if f.PriceMin != 0 {
		result["price_min"] = f.PriceMin
	}
	if f.PriceMax != 0 {
		result["price_max"] = f.PriceMax
	}
	if f.DepositMax != 0 {
		result["deposit_max"] = f.DepositMax
	}
	if f.PerPage != 0 {
		result["per_page"] = f.PerPage
	}
	if f.Page != 0 {
		result["page"] = f.Page
	}

	return result
}
