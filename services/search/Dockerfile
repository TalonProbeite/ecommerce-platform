FROM golang:1.27-alpine AS builder

RUN apk add --no-cache ca-certificates

WORKDIR /app

COPY search/go.mod search/go.sum ./search/
COPY pkg/shared/go.mod pkg/shared/go.sum ./pkg/shared/

WORKDIR /app/search

RUN go mod download

COPY search/ ./
COPY pkg/shared/ ../pkg/shared/

RUN CGO_ENABLED=0 GOOS=linux GOARCH=amd64 \
    go build -ldflags="-s -w" \
    -o /search-service \
    ./cmd/app/main.go && \
    CGO_ENABLED=0 GOOS=linux GOARCH=amd64 \
    go build -ldflags="-s -w" \
    -o /search-seeder \
    ./cmd/seed/main.go


FROM alpine:latest

COPY --from=builder /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/

WORKDIR /app

RUN addgroup -S appgroup && \
    adduser -S appuser -G appgroup

USER appuser

COPY --from=builder /search-service ./search-service
COPY --from=builder /search-seeder ./search-seeder

EXPOSE 8080

CMD ["./search-service"]
