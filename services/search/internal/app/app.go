package app

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"shop/search/internal/application"
	"shop/search/internal/config"
	"shop/search/internal/infra/meili"
	"shop/search/internal/infra/repository"
	"shop/search/internal/transport/http/handler"
	"shop/shared/events"
	"shop/shared/logger"
	"shop/shared/rabbitmq"
	"shop/shared/redisx"
	"syscall"
	"time"

	"github.com/labstack/echo/v4"
	"github.com/meilisearch/meilisearch-go"
	"github.com/redis/go-redis/v9"

	transporthttp "shop/search/internal/transport/http"
)

type App struct {
	cfg    *config.Config
	log    *slog.Logger
	echo   *echo.Echo
	meili  meilisearch.ServiceManager
	rdb    *redis.Client
	rabbit *rabbitmq.RabbitClient
}

const searchCatalogQueue = "search.catalog-events"

var searchCatalogRoutingKeys = []string{
	events.ProductCreatedEventKey,
	events.ProductUpdatedEventKey,
	events.ProductDeletedEventKey,
	events.CategoryCreatedEventKey,
	events.CategoryUpdatedEventKey,
	events.CategoryDeletedEventKey,
	events.StockChangedEventKey,
}

func New(cfg *config.Config) (*App, error) {
	log := logger.Init(cfg.App.Env)

	rdb, err := redisx.NewRedisClient(cfg.Redis.RedisURL)
	if err != nil {
		return nil, fmt.Errorf("failed to connect to redis: %w", err)
	}

	rabbit, eventPublisher, _, err := initRabbitMQ(cfg.Rabbit.RabbitURL, log)
	if err != nil {
		return nil, fmt.Errorf("error initializing rabbit: %w", err)
	}

	ctx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()

	meiliSearch, err := meili.NewMeiliClient(cfg.Meili.MeiliURL, cfg.Meili.APIKey, ctx)
	if err != nil {
		return nil, fmt.Errorf("meilisearch client initialization error: %w", err)
	}

	meiliRepo := repository.NewMeiliRepo(meiliSearch)

	err = meiliRepo.Init(ctx)
	if err != nil {
		return nil, fmt.Errorf("failed to init index meilisearch: %w", err)
	}

	searchService := application.NewSearchService(meiliRepo, eventPublisher)

	h := transporthttp.Handlers{
		HealthHandler: handler.NewHealthHandler(),
		ReadyzHandler: handler.NewReadyzHandler(rdb, rabbit, meiliSearch),
		SearchHandler: handler.NewSearchService(searchService, log),
	}

	e := transporthttp.NewRouter(cfg, log, h)

	a := App{
		cfg:    cfg,
		log:    log,
		meili:  meiliSearch,
		rdb:    rdb,
		rabbit: rabbit,
		echo:   e,
	}

	return &a, nil
}

func initRabbitMQ(rabbitURL string, log *slog.Logger) (*rabbitmq.RabbitClient, *rabbitmq.EventPublisher, *rabbitmq.Consumer, error) {
	rabbit, err := rabbitmq.NewRabbitClient(rabbitURL)
	if err != nil {
		return nil, nil, nil, fmt.Errorf("failed to connect to rabbitmq: %w", err)
	}

	closeRabbit := func() {
		if closeErr := rabbit.Close(); closeErr != nil {
			log.Error("failed to close rabbitmq", slog.Any("err", closeErr))
		}
	}

	if err = declareSearchTopology(rabbit); err != nil {
		closeRabbit()
		return nil, nil, nil, fmt.Errorf("failed to init rabbitmq topology: %w", err)
	}

	eventPublisher, err := rabbitmq.NewEventPublisher(rabbit)
	if err != nil {
		closeRabbit()
		return nil, nil, nil, fmt.Errorf("failed to init event publisher: %w", err)
	}

	catalogConsumer, err := rabbitmq.NewConsumer(rabbit, []string{searchCatalogQueue})
	if err != nil {
		closeRabbit()
		return nil, nil, nil, fmt.Errorf("failed to init catalog consumer: %w", err)
	}

	return rabbit, eventPublisher, catalogConsumer, nil
}

func declareSearchTopology(rabbit *rabbitmq.RabbitClient) error {
	if err := rabbitmq.DeclareExchange(rabbit, events.ExchangeCatalog, events.ExchangeKindTopic); err != nil {
		return err
	}
	if err := rabbitmq.DeclareExchange(rabbit, events.ExchangeSearch, events.ExchangeKindTopic); err != nil {
		return err
	}

	if _, err := rabbit.Chan.QueueDeclare(searchCatalogQueue, true, false, false, false, nil); err != nil {
		return fmt.Errorf("failed to declare queue %q: %w", searchCatalogQueue, err)
	}

	for _, key := range searchCatalogRoutingKeys {
		if err := rabbit.Chan.QueueBind(searchCatalogQueue, key, events.ExchangeCatalog, false, nil); err != nil {
			return fmt.Errorf(
				"failed to bind queue %q to exchange %q with routing key %q: %w",
				searchCatalogQueue,
				events.ExchangeCatalog,
				key,
				err,
			)
		}
	}

	return nil
}

func (a *App) Run() error {
	defer a.closeResources()

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	serverErrCh := make(chan error, 1)

	go func() {
		a.log.Info("starting http server", slog.String("port", a.cfg.App.Port))
		if err := a.echo.Start(":" + a.cfg.App.Port); err != nil && !errors.Is(err, http.ErrServerClosed) {
			serverErrCh <- err
			return
		}
		serverErrCh <- nil
	}()

	select {
	case <-ctx.Done():
		a.log.Info("shutdown signal received")
	case err := <-serverErrCh:
		if err != nil {
			a.log.Error("server failed to start", slog.Any("err", err))
			return fmt.Errorf("server failed to start: %w", err)
		}
	}

	shutdownCtx, cancel := context.WithTimeout(context.Background(), a.cfg.App.ShutdownTimeout)
	defer cancel()

	if err := a.echo.Shutdown(shutdownCtx); err != nil {
		a.log.Error("failed to gracefully shutdown http server", slog.Any("err", err))
		return fmt.Errorf("failed to gracefully shutdown server: %w", err)
	}

	a.log.Info("http server stopped gracefully")
	return nil
}

func (a *App) closeResources() {
	a.log.Info("closing infrastructure connections")

	if a.rabbit != nil {
		if err := a.rabbit.Close(); err != nil {
			a.log.Error("failed to close rabbitmq connection", slog.Any("err", err))
		}
	}

	if a.rdb != nil {
		if err := a.rdb.Close(); err != nil {
			a.log.Error("failed to close redis connection", slog.Any("err", err))
		}
	}

	if a.meili != nil {
		a.meili.Close()
	}
}
