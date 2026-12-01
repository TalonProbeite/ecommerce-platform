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
}

func NewMeiliRepo(meili meilisearch.ServiceManager) *MeiliRepo {
	return &MeiliRepo{meili: meili}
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
		},
		SortableAttributes: []string{"price_per_hour"},
	}

	task, err := r.meili.Index("products").UpdateSettings(ctx, settings)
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
	filterSlice := []string{}
	sort := []string{}

	if filter.PriceMin != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour>=%d", filter.PriceMin))
	}
	if filter.PriceMax != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("price_per_hour<=%d", filter.PriceMax))
	}
	if filter.DepositMax != 0 {
		filterSlice = append(filterSlice, fmt.Sprintf("deposit_amount<=%d", filter.DepositMax))
	}
	if filter.CategoryID != "" {
		filterSlice = append(filterSlice, "category_id="+filter.CategoryID)
	}
	if filter.StoreID != "" {
		filterSlice = append(filterSlice, "store_id="+filter.StoreID)
	}
	if filter.Available != nil {
		filterSlice = append(filterSlice, fmt.Sprintf("available=%t", *filter.Available))
	}

	if filter.SortDirection != "" {
		sortDir := ""
		if filter.SortDirection != "" {
			sortDir = filter.SortDirection
		} else {
			sortDir = "asc"
		}

		sort = append(sort, filter.SortDirection+":"+sortDir)
	}

	req := &meilisearch.SearchRequest{
		Page:        page,
		HitsPerPage: &perPage,

		Filter: filterSlice,

		Sort: sort,
	}

	res, err := r.meili.Index("products").Search(ctx, filter.Q, req)
	if err != nil {
		return &domain.SearchOutput{}, err
	}

	items := make([]domain.Product, 0, len(res.Hits))
	if err := res.Hits.DecodeInto(&items); err != nil {
		return nil, err
	}

	return &domain.SearchOutput{
		Items:      items,
		Page:       res.Page,
		PerPage:    res.HitsPerPage,
		TotalPages: res.TotalPages,
		TotalHits:  res.TotalHits,
	}, nil
}
