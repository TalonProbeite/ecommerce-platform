package application

import (
	"context"
	"encoding/json/v2"
	"fmt"
	"time"

	"shop/search/internal/domain"
	"shop/shared/events"
)

type SearchService struct {
	searcher       domain.Searcher
	eventPublisher domain.EventPublisher
}

func NewSearchService(searcher domain.Searcher, eventPublisher domain.EventPublisher) *SearchService {
	return &SearchService{
		searcher:       searcher,
		eventPublisher: eventPublisher,
	}
}

func (s *SearchService) Search(
	ctx context.Context,
	filter *domain.SearchFilter,
) (*domain.SearchOutput, error) {
	result, err := s.searcher.Search(ctx, filter)
	if err != nil {
		return nil, fmt.Errorf("failed to search: %w", err)
	}

	payload, err := json.Marshal(events.SearchPerformedEvent{
		Filters:      filter.ToMap(),
		Query:        filter.Q,
		Timestamp:    time.Now().Unix(),
		ResultsCount: int(result.TotalHits),
	})

	err = s.eventPublisher.PublishEvent(
		events.SearchPerformedEventKey,
		events.ExchangeSearch,
		payload,)

	if err != nil {
		
	}

}
