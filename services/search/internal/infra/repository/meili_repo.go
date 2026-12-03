package repository

import (
	"context"
	"fmt"
	"shop/search/internal/domain"
	"time"

	"github.com/meilisearch/meilisearch-go"
)

type MeiliRepo struct {
	meili meilisearch.ServiceManager
	index meilisearch.IndexManager
}

func NewMeiliRepo(meili meilisearch.ServiceManager) *MeiliRepo {
	index := meili.Index("products")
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

	_, err = r.meili.WaitForTask(ctx, task.TaskUID, 100*time.Millisecond)
	if err != nil {
		return fmt.Errorf("wait for meilisearch migration: %w", err)
	}

	return nil
}

func (r *MeiliRepo) Search(ctx context.Context, filter *domain.SearchFilter) (*domain.SearchOutput, error) {
	page, perPage := int64(filter.Page), int64(filter.PerPage)

	filterSlice := []string{
		"(delete_at IS NULL OR delete_at NOT EXISTS)",
		"is_active = true",
	}

	if filter.PriceMin != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour >= %d", filter.PriceMin))
	}
	if filter.PriceMax != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour <= %d", filter.PriceMax))
	}
	if filter.DepositMax != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("deposit_amount <= %d", filter.DepositMax))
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

func (r *MeiliRepo) SoftDelete(ctx context.Context, product domain.ProductTombstone) error {
	_, err := r.index.UpdateDocuments(ctx, []domain.ProductTombstone{product}, nil)
	if err != nil {
		return fmt.Errorf("failed to soft delete product: %s. error: %w", product.ID, err)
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
