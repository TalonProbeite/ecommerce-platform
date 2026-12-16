package dto

type ProductData struct {
	IsActive      *bool  `json:"is_active" validate:"required"`
	ID            string `json:"product_id" validate:"required,uuid7"`
	StoreID       string `json:"store_id" validate:"required,uuid7"`
	CategoryID    string `json:"category_id" validate:"required,uuid7"`
	Name          string `json:"name" validate:"required"`
	PricePerHour  int    `json:"price_per_hour" validate:"required,gt=0"`
	DepositAmount int    `json:"deposit_amount"`
}

type ProductImageData struct {
	URL          *string `json:"url"`
	MainImageURL *string `json:"main_image_url"`
	ProductID    string  `json:"product_id"`
	StoreID      string  `json:"store_id"`
	ImageID      string  `json:"image_id"`
	IsMain       bool    `json:"is_main"`
}
