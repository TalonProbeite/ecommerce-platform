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
