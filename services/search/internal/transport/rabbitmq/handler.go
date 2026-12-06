package rabbitmq

import (
	"context"
	json "encoding/json/v2"
	"fmt"
	"log/slog"
	"shop/search/internal/domain"
	"shop/search/internal/transport/http/rabbitmq/dto"
	"shop/shared/events"
	sharedrabbit "shop/shared/rabbitmq"
	"time"
)

// CatalogEventHandler keeps the Meilisearch index in sync with catalog events.
type CatalogEventHandler struct {
	indexer domain.Indexer
	log     *slog.Logger
}

func NewCatalogEventHandler(indexer domain.Indexer, log *slog.Logger) *CatalogEventHandler {
	return &CatalogEventHandler{
		indexer: indexer,
		log:     log,
	}
}

func (h *CatalogEventHandler) Handlers() map[string]sharedrabbit.HandlerFunc {
	return map[string]sharedrabbit.HandlerFunc{
		events.ProductCreatedEventKey:  h.HandleProductCreated,
		events.ProductUpdatedEventKey:  h.HandleProductUpdated,
		events.ProductDeletedEventKey:  h.HandleProductDeleted,
		events.ProductImageAddedKey:    h.HandleProductImageAdded,
		events.ProductImageUpdatedKey:  h.HandleProductImageUpdated,
		events.CategoryCreatedEventKey: h.HandleCategoryCreated,
		events.CategoryUpdatedEventKey: h.HandleCategoryUpdated,
		events.CategoryDeletedEventKey: h.HandleCategoryDeleted,
		events.StockChangedEventKey:    h.HandleStockChanged,
	}
}

func (h *CatalogEventHandler) HandleProductCreated(ctx context.Context, body []byte) error {
	return h.upsertProduct(ctx, events.ProductCreatedEventKey, body, true)
}

func (h *CatalogEventHandler) HandleProductUpdated(ctx context.Context, body []byte) error {
	return h.upsertProduct(ctx, events.ProductUpdatedEventKey, body, false)
}

func (h *CatalogEventHandler) HandleProductDeleted(ctx context.Context, body []byte) error {
	var event struct {
		ID string `json:"product_id"`
	}

	if err := json.Unmarshal(body, &event); err != nil {
		return fmt.Errorf("unmarshal %s event: %w: %w", events.ProductDeletedEventKey, err, sharedrabbit.ErrUnrecoverable)
	}

	if event.ID == "" {
		return fmt.Errorf("%s event requires product_id: %w", events.ProductDeletedEventKey, sharedrabbit.ErrUnrecoverable)
	}

	if err := h.indexer.SoftDelete(ctx, event.ID); err != nil {
		return fmt.Errorf("delete product %s: %w", event.ID, err)
	}

	h.log.InfoContext(ctx, "product removed from search index", slog.String("product_id", event.ID))

	return nil
}

func (h *CatalogEventHandler) HandleProductImageAdded(ctx context.Context, body []byte) error {
	return h.upsertProductImage(ctx, events.ProductImageAddedKey, body, true)
}

func (h *CatalogEventHandler) HandleProductImageUpdated(ctx context.Context, body []byte) error {
	return h.upsertProductImage(ctx, events.ProductImageUpdatedKey, body, false)
}

func (h *CatalogEventHandler) upsertProductImage(
	ctx context.Context,
	eventKey string,
	body []byte,
	requireImage bool,
) error {
	var event dto.ProductImageData

	if err := json.Unmarshal(body, &event); err != nil {
		return fmt.Errorf("unmarshal %s event: %w: %w", eventKey, err, sharedrabbit.ErrUnrecoverable)
	}

	if event.ProductID == "" {
		return fmt.Errorf("%s event requires product_id: %w", eventKey, sharedrabbit.ErrUnrecoverable)
	}

	if requireImage && event.ImageID == "" {
		return fmt.Errorf("%s event requires image_id: %w", eventKey, sharedrabbit.ErrUnrecoverable)
	}

	if event.MainImageURL != nil && *event.MainImageURL == "" {
		event.MainImageURL = nil
	}

	image := domain.ProductImageUpsert{
		ID:           event.ProductID,
		MainImageURL: event.MainImageURL,
	}

	if err := h.indexer.UpsertProductImage(ctx, image); err != nil {
		return fmt.Errorf("update main image for product %s: %w", event.ProductID, err)
	}

	h.log.InfoContext(
		ctx,
		"product main image updated in search index",
		slog.String("routing_key", eventKey),
		slog.String("product_id", event.ProductID),
		slog.String("image_id", event.ImageID),
	)

	return nil
}

func (h *CatalogEventHandler) HandleStockChanged(ctx context.Context, body []byte) error {
	var event dto.Stock

	if err := json.Unmarshal(body, &event); err != nil {
		return fmt.Errorf("unmarshal %s event: %w: %w", events.StockChangedEventKey, err, sharedrabbit.ErrUnrecoverable)
	}

	if event.ID == "" {
		return fmt.Errorf("%s event requires product_id: %w", events.StockChangedEventKey, sharedrabbit.ErrUnrecoverable)
	}

	stock := domain.StockUpsert{
		ID:        event.ID,
		Available: event.IsAvailable(),
	}

	if err := h.indexer.UpsertStock(ctx, stock); err != nil {
		return fmt.Errorf("update stock for product %s: %w", event.ID, err)
	}

	h.log.InfoContext(
		ctx,
		"product stock updated in search index",
		slog.String("product_id", event.ID),
		slog.Bool("available", stock.Available),
	)

	return nil
}

func (h *CatalogEventHandler) HandleCategoryCreated(ctx context.Context, body []byte) error {
	return h.ignoreCategoryEvent(ctx, events.CategoryCreatedEventKey, body)
}

func (h *CatalogEventHandler) HandleCategoryUpdated(ctx context.Context, body []byte) error {
	return h.ignoreCategoryEvent(ctx, events.CategoryUpdatedEventKey, body)
}

func (h *CatalogEventHandler) HandleCategoryDeleted(ctx context.Context, body []byte) error {
	return h.ignoreCategoryEvent(ctx, events.CategoryDeletedEventKey, body)
}

func (h *CatalogEventHandler) ignoreCategoryEvent(ctx context.Context, eventKey string, body []byte) error {
	var event struct {
		CategoryID string `json:"category_id"`
	}

	if err := json.Unmarshal(body, &event); err != nil {
		return fmt.Errorf("unmarshal %s event: %w: %w", eventKey, err, sharedrabbit.ErrUnrecoverable)
	}

	h.log.InfoContext(
		ctx,
		"category event has no search index projection",
		slog.String("routing_key", eventKey),
		slog.String("category_id", event.CategoryID),
	)

	return nil
}

func (h *CatalogEventHandler) upsertProduct(
	ctx context.Context,
	eventKey string,
	body []byte,
	created bool,
) error {
	var event struct {
		OccurredAt time.Time `json:"occurred_at"`
		dto.ProductData
	}

	if err := json.Unmarshal(body, &event); err != nil {
		return fmt.Errorf("unmarshal %s event: %w: %w", eventKey, err, sharedrabbit.ErrUnrecoverable)
	}

	if event.ID == "" {
		return fmt.Errorf("%s event requires product_id: %w", eventKey, sharedrabbit.ErrUnrecoverable)
	}

	isActive := event.IsActive != nil && *event.IsActive

	product := domain.ProductUpsert{
		ID:         event.ID,
		Name:       event.Name,
		CategoryID: event.CategoryID,
		StoreID:    event.StoreID,
		Price:      event.PricePerHour,
		Deposit:    event.DepositAmount,
		IsActive:   isActive,
	}

	if created && !event.OccurredAt.IsZero() {
		product.CreatedAt = event.OccurredAt.Unix()
	}

	if err := h.indexer.UpsertProduct(ctx, &product); err != nil {
		return fmt.Errorf("index product %s: %w", event.ID, err)
	}

	h.log.InfoContext(
		ctx,
		"product indexed",
		slog.String("routing_key", eventKey),
		slog.String("product_id", event.ID),
	)

	return nil
}
