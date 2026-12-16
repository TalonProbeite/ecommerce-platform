package domain

import "errors"

var (
	ErrInvalidQuery = errors.New("invalid search query")
	ErrNonCritical  = errors.New("non-critical error")
)
