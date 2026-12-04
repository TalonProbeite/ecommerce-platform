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

	setIfNotZero(result, "category_id", f.CategoryID)
	setIfNotZero(result, "store_id", f.StoreID)
	setIfNotZero(result, "sort", f.Sort)
	setIfNotZero(result, "sort_direction", f.SortDirection)
	setIfNotZero(result, "price_min", f.PriceMin)
	setIfNotZero(result, "price_max", f.PriceMax)
	setIfNotZero(result, "deposit_max", f.DepositMax)
	setIfNotZero(result, "per_page", f.PerPage)
	setIfNotZero(result, "page", f.Page)

	return result
}

func setIfNotZero[T comparable](m map[string]any, key string, val T) {
	var zero T
	if val != zero {
		m[key] = val
	}
}
