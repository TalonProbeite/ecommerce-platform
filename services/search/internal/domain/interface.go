package domain

import "context"

type Searcher interface {
	Search(ctx context.Context, filter *SearchFilter) (*SearchOutput, error)
}

type Indexer interface {
	UpsertProduct(ctx context.Context, product *ProductUpsert) error
	UpsertProductImage(ctx context.Context, image ProductImageUpsert) error
	UpsertStock(ctx context.Context, stock StockUpsert) error
	SoftDelete(ctx context.Context, id string) error
}

type EventPublisher interface {
	PublishEvent(eventKey, eventExchange string, payload []byte) error
}
