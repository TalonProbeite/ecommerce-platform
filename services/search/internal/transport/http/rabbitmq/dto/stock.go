package dto

type Stock struct {
	ID        string `json:"product_id" validate:"required,uuid7"`
	StoreID   string `json:"store_id" validate:"required,uuid7"`
	Quantity  int    `json:"quantity"`
	Reserved  int    `json:"reserved"`
	Available int    `json:"available"`
}

// IsAvailable reports whether the stock has at least one rentable unit.
func (s Stock) IsAvailable() bool {
	if s.Quantity != 0 || s.Reserved != 0 {
		return s.Quantity-s.Reserved > 0
	}

	return s.Available > 0
}
