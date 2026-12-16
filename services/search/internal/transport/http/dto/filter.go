package dto

import (
	"errors"
	"fmt"
	"shop/search/internal/domain"
	"strconv"
	"strings"
)

type SearchRequest struct {
	Q             string `query:"q"`
	PriceMax      string `query:"price_max"`
	PriceMin      string `query:"price_min"`
	DepositMax    string `query:"deposit_max"`
	CategoryID    string `query:"category_id"`
	StoreID       string `query:"store_id"`
	Available     string `query:"available"`
	Sort          string `query:"sort"`
	SortDirection string `query:"sort_direction"`
	PerPage       string `query:"per_page"`
	Page          string `query:"page"`
}

const (
	defaultPerPage = 20
	defaultPage    = 1
)

func (r *SearchRequest) ToFilter() (domain.SearchFilter, error) {
	var errs []error

	atoi := func(name, s string, def int) int {
		if s == "" {
			return def
		}
		n, err := strconv.Atoi(s)
		if err != nil {
			errs = append(errs, fmt.Errorf("%s: must be a number", name))
			return def
		}
		return n
	}

	atoiPtr := func(name, s string) *int {
		if s == "" {
			return nil
		}
		n, err := strconv.Atoi(s)
		if err != nil {
			errs = append(errs, fmt.Errorf("%s: must be a number", name))
			return nil
		}
		return &n
	}

	f := domain.SearchFilter{
		Q:             strings.TrimSpace(r.Q),
		PriceMin:      atoiPtr("price_min", r.PriceMin),
		PriceMax:      atoiPtr("price_max", r.PriceMax),
		DepositMax:    atoiPtr("deposit_max", r.DepositMax),
		CategoryID:    strings.ToLower(strings.TrimSpace(r.CategoryID)),
		StoreID:       strings.ToLower(strings.TrimSpace(r.StoreID)),
		Sort:          strings.ToLower(strings.TrimSpace(r.Sort)),
		SortDirection: strings.ToLower(strings.TrimSpace(r.SortDirection)),
		PerPage:       atoi("per_page", r.PerPage, defaultPerPage),
		Page:          atoi("page", r.Page, defaultPage),
	}

	if r.Available != "" {
		b, err := strconv.ParseBool(r.Available)
		if err != nil {
			errs = append(errs, errors.New("available: must be a bool"))
		}
		f.Available = &b
	}

	if f.Sort != "" && f.SortDirection == "" {
		f.SortDirection = "asc"
	}

	if f.PriceMax != nil && f.PriceMin != nil && *f.PriceMin > *f.PriceMax {
		errs = append(errs, errors.New("price_min must be <= price_max"))
	}

	if len(errs) > 0 {
		return domain.SearchFilter{}, fmt.Errorf("%w: %w", domain.ErrInvalidQuery, errors.Join(errs...))
	}
	return f, nil
}
