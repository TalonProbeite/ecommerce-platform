package repository

import (
	"context"
	"fmt"
	"shop/search/internal/domain"
	"time"

	"github.com/meilisearch/meilisearch-go"
)

const (
	// IndexName is the Meilisearch index owned by the search service.
	IndexName = "products"
	// PrimaryKey is the document identifier field used by the search index.
	PrimaryKey = "id"

	taskWaitInterval = 100 * time.Millisecond
)

var _ domain.Indexer = (*MeiliRepo)(nil)

type MeiliRepo struct {
	meili meilisearch.ServiceManager
	index meilisearch.IndexManager
}

func NewMeiliRepo(meili meilisearch.ServiceManager) *MeiliRepo {
	index := meili.Index(IndexName)
	return &MeiliRepo{
		meili: meili,
		index: index,
	}
}

func (r *MeiliRepo) Init(ctx context.Context) error {
	settings := &meilisearch.Settings{
		SearchableAttributes: []string{"name"},
		FilterableAttributes: []string{
			"price_per_hour",
			"deposit_amount",
			"available",
			"store_id",
			"category_id",
			"delete_at",
			"is_active",
		},
		SortableAttributes: []string{"price_per_hour"},
	}

	task, err := r.index.UpdateSettings(ctx, settings)
	if err != nil {
		return fmt.Errorf("update meilisearch settings: %w", err)
	}

	if waitErr := r.waitForTask(ctx, task.TaskUID, "meilisearch settings update"); waitErr != nil {
		return waitErr
	}

	task, err = r.index.UpdateIndex(ctx, &meilisearch.UpdateIndexRequestParams{PrimaryKey: PrimaryKey})
	if err != nil {
		return fmt.Errorf("update meilisearch primary key: %w", err)
	}

	if waitErr := r.waitForTask(ctx, task.TaskUID, "meilisearch primary key update"); waitErr != nil {
		return waitErr
	}

	return nil
}

func (r *MeiliRepo) waitForTask(ctx context.Context, taskUID int64, action string) error {
	task, err := r.meili.WaitForTask(ctx, taskUID, taskWaitInterval)
	if err != nil {
		return fmt.Errorf("wait for %s: %w", action, err)
	}

	if task.Status != meilisearch.TaskStatusSucceeded {
		return fmt.Errorf(
			"%s task %d finished with status %q: %s",
			action,
			task.TaskUID,
			task.Status,
			task.Error.Message,
		)
	}

	return nil
}

func (r *MeiliRepo) Search(ctx context.Context, filter *domain.SearchFilter) (*domain.SearchOutput, error) {
	page, perPage := int64(filter.Page), int64(filter.PerPage)

	filterSlice := []string{
		"(delete_at IS NULL OR delete_at NOT EXISTS)",
		"is_active = true",
	}

	if filter.PriceMin != nil {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour >= %d", *filter.PriceMin))
	}
	if filter.PriceMax != nil {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour <= %d", *filter.PriceMax))
	}
	if filter.DepositMax != nil {
		filterSlice = append(filterSlice, fmt.Sprintf("deposit_amount <= %d", *filter.DepositMax))
	}
	if filter.CategoryID != "" {
		filterSlice = append(filterSlice, fmt.Sprintf(`category_id = "%s"`, filter.CategoryID)) //nolint:gocritic
	}
	if filter.StoreID != "" {
		filterSlice = append(filterSlice, fmt.Sprintf(`store_id = "%s"`, filter.StoreID)) //nolint:gocritic
	}
	if filter.Available != nil {
		filterSlice = append(filterSlice, fmt.Sprintf("available = %t", *filter.Available))
	}

	sort := []string{}
	if filter.Sort != "" {
		dir := filter.SortDirection
		if dir == "" {
			dir = "asc"
		}
		sort = append(sort, filter.Sort+":"+dir)
	}

	req := &meilisearch.SearchRequest{
		Page:        page,
		HitsPerPage: &perPage,
		Filter:      filterSlice,
		Sort:        sort,
	}

	res, err := r.index.Search(ctx, filter.Q, req)
	if err != nil {
		return nil, fmt.Errorf("meilisearch search: %w", err)
	}

	items := make([]domain.Product, 0, len(res.Hits))
	if err := res.Hits.DecodeInto(&items); err != nil {
		return nil, fmt.Errorf("decode search hits: %w", err)
	}

	return &domain.SearchOutput{
		Items:      items,
		Page:       res.Page,
		PerPage:    res.HitsPerPage,
		TotalPages: res.TotalPages,
		TotalHits:  res.TotalHits,
	}, nil
}

func (r *MeiliRepo) Delete(ctx context.Context, id string) error {
	_, err := r.index.DeleteDocument(ctx, id, nil)
	if err != nil {
		return fmt.Errorf("failed to delete the document %s , error:%w", id, err)
	}

	return nil
}

func (r *MeiliRepo) SoftDelete(ctx context.Context, id string) error {
	tombstone := domain.ProductTombstone{
		ID:       id,
		DeleteAt: time.Now().Unix(),
	}

	_, err := r.index.UpdateDocuments(ctx, []domain.ProductTombstone{tombstone}, nil)
	if err != nil {
		return fmt.Errorf("failed to soft delete product: %s. error: %w", tombstone.ID, err)
	}

	return nil
}

func (r *MeiliRepo) UpsertProduct(
	ctx context.Context,
	product *domain.ProductUpsert,
) error {
	_, err := r.index.UpdateDocuments(ctx, []*domain.ProductUpsert{product}, nil)
	if err != nil {
		return fmt.Errorf("failed to update  document. id:%s , err:%w", product.ID, err)
	}

	return nil
}

func (r *MeiliRepo) UpsertProductImage(
	ctx context.Context,
	image domain.ProductImageUpsert,
) error {
	_, err := r.index.UpdateDocuments(ctx, []domain.ProductImageUpsert{image}, nil)
	if err != nil {
		return fmt.Errorf("failed to update document image. id:%s , err:%w", image.ID, err)
	}

	return nil
}

func (r *MeiliRepo) UpsertStock(
	ctx context.Context,
	stock domain.StockUpsert,
) error {
	_, err := r.index.UpdateDocuments(ctx, []domain.StockUpsert{stock}, nil)
	if err != nil {
		return fmt.Errorf("failed to update  document stock . id:%s , err:%w", stock.ID, err)
	}

	return nil
}
