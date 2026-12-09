package handler

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"shop/shared/rabbitmq"
	"time"

	"github.com/labstack/echo/v4"
	"github.com/meilisearch/meilisearch-go"
	"golang.org/x/sync/errgroup"
)

type ReadyzHandler struct {
	rabbit *rabbitmq.RabbitClient
	meili  meilisearch.ServiceManager
}

func NewReadyzHandler(rabbit *rabbitmq.RabbitClient, meili meilisearch.ServiceManager) *ReadyzHandler {
	return &ReadyzHandler{
		rabbit: rabbit,
		meili:  meili,
	}
}

func (r *ReadyzHandler) Check(c echo.Context) error {
	reqCtx := c.Request().Context()

	timeoutCtx, cancel := context.WithTimeout(reqCtx, 2*time.Second)
	defer cancel()

	g, gCtx := errgroup.WithContext(timeoutCtx)

	g.Go(func() error {
		return r.checkRabbit()
	})

	g.Go(func() error {
		return r.checkMeili(gCtx)
	})

	if err := g.Wait(); err != nil {
		return c.JSON(http.StatusServiceUnavailable, echo.Map{
			"status": "unavailable",
			"error":  err.Error(),
		})
	}

	return c.JSON(http.StatusOK, echo.Map{
		"status": "ok",
	})
}

func (r *ReadyzHandler) checkRabbit() error {
	if r.rabbit == nil || r.rabbit.Conn == nil {
		return errors.New("rabbitmq connection is nil")
	}
	if r.rabbit.Conn.IsClosed() {
		return errors.New("rabbitmq connection is closed")
	}
	return nil
}

func (r *ReadyzHandler) checkMeili(ctx context.Context) error {
	if r.meili == nil {
		return errors.New("meilisearch client is nil")
	}
	if _, err := r.meili.Health(ctx); err != nil {
		return fmt.Errorf("error connecting to meilisearch: %w", err)
	}
	return nil
}
