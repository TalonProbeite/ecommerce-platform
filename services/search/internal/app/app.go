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
	catalogtransport "shop/search/internal/transport/rabbitmq"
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
	cfg      *config.Config
	log      *slog.Logger
	echo     *echo.Echo
	meili    meilisearch.ServiceManager
	rdb      *redis.Client
	rabbit   *rabbitmq.RabbitClient
	consumer *rabbitmq.Consumer
	router   *rabbitmq.EventRouter
}

const searchCatalogQueue = "search.catalog-events"

var searchCatalogRoutingKeys = []string{
	events.ProductCreatedEventKey,
	events.ProductUpdatedEventKey,
	events.ProductDeletedEventKey,
	events.ProductImageAddedKey,
	events.ProductImageUpdatedKey,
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

	rabbit, eventPublisher, catalogConsumer, err := initRabbitMQ(cfg.Rabbit.RabbitURL, log)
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

	catalogHandlers := catalogtransport.NewCatalogEventHandler(meiliRepo, log)
	router := rabbitmq.NewEventRouter(catalogConsumer.ConsumerList, catalogHandlers.Handlers(), log)

	h := transporthttp.Handlers{
		HealthHandler: handler.NewHealthHandler(),
		ReadyzHandler: handler.NewReadyzHandler(rdb, rabbit, meiliSearch),
		SearchHandler: handler.NewSearchService(searchService, log),
	}

	e := transporthttp.NewRouter(cfg, log, h)

	a := App{
		cfg:      cfg,
		log:      log,
		meili:    meiliSearch,
		rdb:      rdb,
		rabbit:   rabbit,
		consumer: catalogConsumer,
		router:   router,
		echo:     e,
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

	routerCtx, cancelRouter := context.WithCancel(ctx)
	defer cancelRouter()

	serverErrCh := make(chan error, 1)
	routerErrCh := make(chan error, 1)

	go func() {
		a.log.Info("starting http server", slog.String("port", a.cfg.App.Port))
		if err := a.echo.Start(":" + a.cfg.App.Port); err != nil && !errors.Is(err, http.ErrServerClosed) {
			serverErrCh <- err
			return
		}
		serverErrCh <- nil
	}()

	go func() {
		a.log.Info("starting catalog event router")
		routerErrCh <- a.router.Run(routerCtx)
	}()

	var runErr error
	routerStopped := false

	select {
	case <-ctx.Done():
		a.log.Info("shutdown signal received")
	case err := <-serverErrCh:
		if err != nil {
			a.log.Error("server failed to start", slog.Any("err", err))
			runErr = fmt.Errorf("server failed to start: %w", err)
		}
	case err := <-routerErrCh:
		routerStopped = true
		if err != nil {
			a.log.Error("catalog event router stopped", slog.Any("err", err))
			runErr = fmt.Errorf("catalog event router stopped: %w", err)
		}
	}

	cancelRouter()

	if !routerStopped {
		if err := <-routerErrCh; err != nil {
			a.log.Error("catalog event router stopped with error", slog.Any("err", err))
		}
	}

	a.log.Info("catalog event router stopped")

	shutdownCtx, cancel := context.WithTimeout(context.Background(), a.cfg.App.ShutdownTimeout)
	defer cancel()

	if err := a.echo.Shutdown(shutdownCtx); err != nil {
		a.log.Error("failed to gracefully shutdown http server", slog.Any("err", err))
		return fmt.Errorf("failed to gracefully shutdown server: %w", err)
	}

	a.log.Info("http server stopped gracefully")
	return runErr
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
