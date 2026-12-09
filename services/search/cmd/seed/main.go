package main

import (
	"context"
	"fmt"
	"log"
	"os"
	"os/signal"
	"shop/search/internal/infra/meili"
	"shop/search/internal/seeder"
	"syscall"
)

const defaultMeiliURL = "http://127.0.0.1:7700"

func main() {
	if err := run(); err != nil {
		log.Fatalf("search seed failed: %v", err)
	}
}

func run() error {
	if os.Getenv("APP_ENV") == "production" {
		return fmt.Errorf("DEMO search seed must not run in production")
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	client, err := meili.NewMeiliClient(meiliURL(), os.Getenv("MEILI_API_KEY"), ctx)
	if err != nil {
		return err
	}
	defer client.Close()

	count, err := seeder.New(client, mediaBaseURL()).Run(ctx)
	if err != nil {
		return err
	}

	log.Printf("Seeded %d DEMO products into Meilisearch.", count) //nolint:gosec // count is an int, not user input.

	return nil
}

func meiliURL() string {
	if url := os.Getenv("MEILI_URL"); url != "" {
		return url
	}

	return defaultMeiliURL
}

func mediaBaseURL() string {
	if url := os.Getenv("CATALOG_MEDIA_PUBLIC_URL"); url != "" {
		return url
	}

	return seeder.DefaultMediaBaseURL
}
