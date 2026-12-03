package dto

type Stock struct {
	ID        string `json:"product_id" validate:"required,uuid7"`
	Available int    `json:"available" validate:"required"`
}
