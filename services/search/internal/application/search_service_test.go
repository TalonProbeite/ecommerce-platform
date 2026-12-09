package application

import (
	"context"
	"encoding/json"
	"errors"
	"strings"
	"testing"

	"shop/search/internal/domain"
	"shop/shared/events"
)

type fakeSearcher struct {
	result *domain.SearchOutput
	err    error
	filter *domain.SearchFilter
	calls  int
}

func (f *fakeSearcher) Search(_ context.Context, filter *domain.SearchFilter) (*domain.SearchOutput, error) {
	f.calls++
	f.filter = filter

	return f.result, f.err
}

type fakePublisher struct {
	err      error
	key      string
	exchange string
	payload  []byte
	calls    int
}

func (f *fakePublisher) PublishEvent(key, exchange string, payload []byte) error {
	f.calls++
	f.key = key
	f.exchange = exchange
	f.payload = payload

	return f.err
}

func TestSearchServiceReturnsResultAndPublishesEvent(t *testing.T) {
	result := &domain.SearchOutput{
		Items:      []domain.Product{{ID: "product-id", Name: "Drill"}},
		Page:       1,
		PerPage:    20,
		TotalPages: 1,
		TotalHits:  1,
	}
	searcher := &fakeSearcher{result: result}
	publisher := &fakePublisher{}
	service := NewSearchService(searcher, publisher)

	filter := &domain.SearchFilter{
		Q:          "drill",
		CategoryID: "category-id",
		PerPage:    20,
		Page:       1,
	}

	got, err := service.Search(context.Background(), filter)
	if err != nil {
		t.Fatalf("Search() error = %v", err)
	}
	if got != result {
		t.Fatalf("Search() result = %#v, want %#v", got, result)
	}
	if searcher.filter != filter {
		t.Fatal("Search() did not pass the filter to the searcher")
	}
	if publisher.calls != 1 {
		t.Fatalf("PublishEvent() calls = %d, want 1", publisher.calls)
	}
	if publisher.key != events.SearchPerformedEventKey {
		t.Fatalf("event key = %q, want %q", publisher.key, events.SearchPerformedEventKey)
	}
	if publisher.exchange != events.ExchangeSearch {
		t.Fatalf("event exchange = %q, want %q", publisher.exchange, events.ExchangeSearch)
	}

	var event events.SearchPerformedEvent
	if err := json.Unmarshal(publisher.payload, &event); err != nil {
		t.Fatalf("decode event: %v", err)
	}
	if event.Query != "drill" {
		t.Errorf("event query = %q", event.Query)
	}
	if event.ResultsCount != 1 {
		t.Errorf("event results count = %d", event.ResultsCount)
	}
	if event.Timestamp == 0 {
		t.Error("event timestamp is zero")
	}
	if event.Filters["category_id"] != "category-id" {
		t.Errorf("event filters = %#v", event.Filters)
	}
}

func TestSearchServiceReturnsSearcherErrorWithoutPublishing(t *testing.T) {
	searcher := &fakeSearcher{err: errors.New("meilisearch unavailable")}
	publisher := &fakePublisher{}
	service := NewSearchService(searcher, publisher)

	result, err := service.Search(context.Background(), &domain.SearchFilter{Q: "drill"})
	if err == nil {
		t.Fatal("Search() error = nil, want error")
	}
	if result != nil {
		t.Fatalf("Search() result = %#v, want nil", result)
	}
	if !strings.Contains(err.Error(), "failed to search") {
		t.Fatalf("Search() error = %v", err)
	}
	if publisher.calls != 0 {
		t.Fatalf("PublishEvent() calls = %d, want 0", publisher.calls)
	}
}

func TestSearchServiceReturnsResultWithNonCriticalPublishError(t *testing.T) {
	result := &domain.SearchOutput{TotalHits: 2}
	searcher := &fakeSearcher{result: result}
	publisher := &fakePublisher{err: errors.New("rabbitmq unavailable")}
	service := NewSearchService(searcher, publisher)

	got, err := service.Search(context.Background(), &domain.SearchFilter{Q: "drill"})
	if got != result {
		t.Fatalf("Search() result = %#v, want %#v", got, result)
	}
	if !errors.Is(err, domain.ErrNonCritical) {
		t.Fatalf("Search() error = %v, want ErrNonCritical", err)
	}
}
