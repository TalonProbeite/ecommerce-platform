package domain

type Product struct {
	ID           string `json:"id"`
	Name         string `json:"name"`
	CategoryID   string `json:"category_id"`
	StoreID      string `json:"store_id"`
	MainImageURL string `json:"main_image_url,omitempty"`
	CreatedAt    int64  `json:"created_at"`
	Price        int    `json:"price_per_hour"`
	Deposit      int    `json:"deposit_amount"`
	Available    bool   `json:"available"`
	IsActive     bool   `json:"is_active"`
}

type SearchOutput struct {
	Items      []Product `json:"items"`
	Page       int64     `json:"page"`
	PerPage    int64     `json:"per_page"`
	TotalPages int64     `json:"total_pages"`
	TotalHits  int64     `json:"total_hits"`
}

type ProductUpsert struct {
	ID         string `json:"id"`
	Name       string `json:"name"`
	CategoryID string `json:"category_id"`
	StoreID    string `json:"store_id"`
	Price      int    `json:"price_per_hour"`
	Deposit    int    `json:"deposit_amount"`
	IsActive   bool   `json:"is_active"`
	CreatedAt  int64  `json:"created_at,omitempty"`
}

type ProductImageUpsert struct {
	MainImageURL *string `json:"main_image_url"`
	ID           string  `json:"id"`
}

type StockUpsert struct {
	ID        string `json:"id"`
	Available bool   `json:"available"`
}

type ProductTombstone struct {
	ID       string `json:"id"`
	DeleteAt int64  `json:"delete_at"`
}
