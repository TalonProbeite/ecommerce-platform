package handler

import (
	"context"
	"encoding/json"
	"errors"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/labstack/echo/v4"

	"shop/search/internal/application"
	"shop/search/internal/domain"
	"shop/shared/validator"
)

type fakeSearcher struct {
	result *domain.SearchOutput
	err    error
}

func (f *fakeSearcher) Search(_ context.Context, _ *domain.SearchFilter) (*domain.SearchOutput, error) {
	return f.result, f.err
}

type fakePublisher struct {
	err error
}

func (f *fakePublisher) PublishEvent(_, _ string, _ []byte) error {
	return f.err
}

func newTestHandler(searcher domain.Searcher, publisher domain.EventPublisher) (*echo.Echo, *SearchHandler) {
	e := echo.New()
	e.Validator = validator.New()

	log := slog.New(slog.NewTextHandler(io.Discard, nil))
	service := application.NewSearchService(searcher, publisher)

	return e, NewSearchService(service, log)
}

func performSearch(e *echo.Echo, h *SearchHandler, target string) *httptest.ResponseRecorder {
	req := httptest.NewRequest(http.MethodGet, target, nil)
	rec := httptest.NewRecorder()
	c := e.NewContext(req, rec)

	_ = h.Search(c)

	return rec
}

func TestSearchHandlerReturnsResults(t *testing.T) {
	result := &domain.SearchOutput{
		Items: []domain.Product{{
			ID:        "product-id",
			Name:      "Drill",
			Available: true,
			IsActive:  true,
		}},
		Page:       2,
		PerPage:    5,
		TotalPages: 3,
		TotalHits:  12,
	}

	e, handler := newTestHandler(&fakeSearcher{result: result}, &fakePublisher{})
	rec := performSearch(e, handler, "/api/v1/search?q=drill&page=2&per_page=5")

	if rec.Code != http.StatusOK {
		t.Fatalf("status = %d, want %d: %s", rec.Code, http.StatusOK, rec.Body.String())
	}

	var output domain.SearchOutput
	if err := json.Unmarshal(rec.Body.Bytes(), &output); err != nil {
		t.Fatalf("decode response: %v", err)
	}
	if output.TotalHits != 12 || output.Page != 2 || output.PerPage != 5 {
		t.Fatalf("response = %#v", output)
	}
	if len(output.Items) != 1 || output.Items[0].Name != "Drill" {
		t.Fatalf("items = %#v", output.Items)
	}
}

func TestSearchHandlerRejectsInvalidRequests(t *testing.T) {
	tests := []struct {
		name   string
		target string
	}{
		{name: "missing query", target: "/api/v1/search"},
		{name: "blank query", target: "/api/v1/search?q=%20%20"},
		{name: "zero page", target: "/api/v1/search?q=drill&page=0"},
		{name: "zero per_page", target: "/api/v1/search?q=drill&per_page=0"},
		{name: "per_page too large", target: "/api/v1/search?q=drill&per_page=101"},
		{name: "invalid price", target: "/api/v1/search?q=drill&price_max=abc"},
		{name: "invalid available", target: "/api/v1/search?q=drill&available=maybe"},
		{name: "invalid price range", target: "/api/v1/search?q=drill&price_min=500&price_max=100"},
	}

	for _, test := range tests {
		t.Run(test.name, func(t *testing.T) {
			e, handler := newTestHandler(&fakeSearcher{}, &fakePublisher{})
			rec := performSearch(e, handler, test.target)

			if rec.Code != http.StatusBadRequest {
				t.Fatalf("status = %d, want %d: %s", rec.Code, http.StatusBadRequest, rec.Body.String())
			}
		})
	}
}

func TestSearchHandlerReturnsInternalErrorWhenSearchFails(t *testing.T) {
	e, handler := newTestHandler(
		&fakeSearcher{err: errors.New("meilisearch unavailable")},
		&fakePublisher{},
	)

	rec := performSearch(e, handler, "/api/v1/search?q=drill")

	if rec.Code != http.StatusInternalServerError {
		t.Fatalf("status = %d, want %d: %s", rec.Code, http.StatusInternalServerError, rec.Body.String())
	}
}

func TestSearchHandlerIgnoresNonCriticalPublishError(t *testing.T) {
	result := &domain.SearchOutput{Items: []domain.Product{}, TotalHits: 0}
	e, handler := newTestHandler(
		&fakeSearcher{result: result},
		&fakePublisher{err: errors.New("rabbitmq unavailable")},
	)

	rec := performSearch(e, handler, "/api/v1/search?q=drill")

	if rec.Code != http.StatusOK {
		t.Fatalf("status = %d, want %d: %s", rec.Code, http.StatusOK, rec.Body.String())
	}
}
