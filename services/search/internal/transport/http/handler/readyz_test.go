package handler

import (
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/labstack/echo/v4"
)

func TestReadyzHandlerUnavailableWithoutDependencies(t *testing.T) {
	e := echo.New()
	h := NewReadyzHandler(nil, nil)

	req := httptest.NewRequest(http.MethodGet, "/api/v1/readyz", nil)
	rec := httptest.NewRecorder()
	c := e.NewContext(req, rec)

	if err := h.Check(c); err != nil {
		t.Fatalf("Check() returned error: %v", err)
	}

	if rec.Code != http.StatusServiceUnavailable {
		t.Fatalf("status = %d, want %d", rec.Code, http.StatusServiceUnavailable)
	}
}

func TestReadyzHandlerCheckRabbitRejectsMissingConnection(t *testing.T) {
	h := &ReadyzHandler{}

	if err := h.checkRabbit(); err == nil {
		t.Fatal("checkRabbit() = nil, want error for missing connection")
	}
}

func TestReadyzHandlerCheckMeiliRejectsMissingClient(t *testing.T) {
	h := &ReadyzHandler{}

	if err := h.checkMeili(t.Context()); err == nil {
		t.Fatal("checkMeili() = nil, want error for missing client")
	}
}
