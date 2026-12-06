package seeder

import (
	"context"
	"fmt"
	"shop/search/internal/domain"
	"shop/search/internal/infra/repository"
	"time"

	"github.com/meilisearch/meilisearch-go"
)

const (
	// IndexName is the Meilisearch index owned by the search service.
	IndexName = repository.IndexName

	batchSize    = 100
	waitInterval = 100 * time.Millisecond
)

// DefaultMediaBaseURL matches the DEMO Catalog public image URL.
const DefaultMediaBaseURL = "https://localhost/catalog/media/catalog"

// Seeder writes the deterministic DEMO catalog into Meilisearch.
type Seeder struct {
	client       meilisearch.ServiceManager
	index        meilisearch.IndexManager
	now          func() time.Time
	mediaBaseURL string
	batchSize    int
}

// New creates a seeder for the search service index.
func New(client meilisearch.ServiceManager, mediaBaseURL string) *Seeder {
	if mediaBaseURL == "" {
		mediaBaseURL = DefaultMediaBaseURL
	}

	return &Seeder{
		client:       client,
		index:        client.Index(IndexName),
		now:          time.Now,
		batchSize:    batchSize,
		mediaBaseURL: mediaBaseURL,
	}
}

// Run initializes the index settings and upserts the DEMO products.
// It returns the number of products written.
func (s *Seeder) Run(ctx context.Context) (int, error) {
	repo := repository.NewMeiliRepo(s.client)
	if err := repo.Init(ctx); err != nil {
		return 0, fmt.Errorf("initialize %q index: %w", IndexName, err)
	}

	dataset := NewDemoDataset().Make()
	createdAt := s.now().Unix()

	products := make([]domain.Product, 0, len(dataset.Products))
	for _, product := range dataset.Products {
		products = append(products, product.Document(createdAt, s.mediaBaseURL))
	}

	primary := repository.PrimaryKey
	documentOptions := &meilisearch.DocumentOptions{PrimaryKey: &primary}

	for start := 0; start < len(products); start += s.batchSize {
		end := min(start+s.batchSize, len(products))

		task, err := s.index.UpdateDocuments(ctx, products[start:end], documentOptions)
		if err != nil {
			return start, fmt.Errorf("index DEMO products: %w", err)
		}

		result, err := s.client.WaitForTask(ctx, task.TaskUID, waitInterval)
		if err != nil {
			return start, fmt.Errorf("wait for DEMO products task %d: %w", task.TaskUID, err)
		}

		if result.Status != meilisearch.TaskStatusSucceeded {
			return start, fmt.Errorf(
				"DEMO products task %d finished with status %q: %s",
				result.TaskUID,
				result.Status,
				result.Error.Message,
			)
		}
	}

	return len(products), nil
}
