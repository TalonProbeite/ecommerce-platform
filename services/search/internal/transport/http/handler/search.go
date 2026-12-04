package handler

import (
	"errors"
	"log/slog"
	"net/http"
	"shop/search/internal/application"
	"shop/search/internal/domain"
	"shop/search/internal/transport/http/dto"

	"github.com/labstack/echo/v4"
)

type SearchHandler struct {
	searchService *application.SearchService
	log           *slog.Logger
}

func NewSearchService(service *application.SearchService, log *slog.Logger) *SearchHandler {
	return &SearchHandler{
		searchService: service,
		log:           log,
	}
}

func (h *SearchHandler) Search(c echo.Context) error {
	var req dto.SearchRequest

	if err := c.Bind(&req); err != nil {
		return c.JSON(http.StatusBadRequest, map[string]string{"error": "invalid request format"})
	}

	filter, err := req.ToFilter()
	if err != nil {
		return c.JSON(http.StatusBadRequest, map[string]string{"error": "invalid request format"})
	}

	if err = c.Validate(&filter); err != nil {
		return c.JSON(http.StatusBadRequest, map[string]string{"error": "invalid request format"})
	}

	result, err := h.searchService.Search(c.Request().Context(), &filter)
	if err != nil {
		if errors.Is(err, domain.ErrNonCritical) {
			h.log.WarnContext(c.Request().Context(), "search completed with side-effect error", "err", err)
		} else {
			h.log.ErrorContext(c.Request().Context(), "search failed", "err", err)
			return c.JSON(http.StatusInternalServerError, map[string]string{"error": "failed to search"})
		}
	}

	return c.JSON(http.StatusOK, result)
}
