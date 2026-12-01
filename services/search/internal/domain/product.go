package domain

type Product struct {
	ID         string `json:"id"`
	Name       string `json:"name"`
	CategoryID string `json:"category_id"`
	StoreID    string `json:"store_id"`
	Price      int    `json:"price_per_hour"`
	Deposit    int    `json:"deposit_amount"`
	Available  bool   `json:"available"`
}

type SearchOutput struct {
	Items      []Product `json:"items"`
	Page       int64     `json:"page"`
	PerPage    int64     `json:"per_page"`
	TotalPages int64     `json:"total_pages"`
	TotalHits  int64     `json:"total_hits"`
}
