# Analytics Service

Laravel-сервис аналитики: принимает события Auth, Order и Search из RabbitMQ, складывает их в ClickHouse и предоставляет HTTP API для чтения агрегатов.

## Локальный запуск

```sh
cd services/analytics
cp .env.example .env
# В .env.example уже есть валидные локальные APP_KEY и JWT_PUBLIC_KEY_B64.
# Для production задайте собственные значения; APP_KEY можно сгенерировать:
#   php artisan key:generate --show
make up
make artisan ARGS="analytics:clickhouse:migrate"
```

`make up` поднимает `analytics-clickhouse`, локальный `analytics-rabbitmq`, `analytics-app`, `analytics-consumer` и `analytics-nginx`. Схема ClickHouse применяется командой `analytics:clickhouse:migrate`; её нужно выполнить один раз после первого запуска или после добавления новых SQL-миграций.

| Компонент | Адрес |
| --- | --- |
| Analytics HTTP / nginx | `https://localhost:8448` |
| Analytics app напрямую | `http://127.0.0.1:8085` |
| ClickHouse HTTP | `http://127.0.0.1:8123` |
| RabbitMQ AMQP | `127.0.0.1:5677` |
| RabbitMQ management | `http://127.0.0.1:15677` |

Локальный nginx проксирует запросы в приложение без изменения пути, поэтому API доступен как `https://localhost:8448/analytics/*` и `https://localhost:8448/api/v1/analytics/*`.

Полезные команды:

```sh
make ps
make logs
make migrate
make seed
make artisan ARGS="analytics:consume --max-messages=5"
make down
```

Проверки на хосте:

```sh
composer install
make test      # PHPUnit
make analyse   # Larastan / PHPStan
make format    # Pint
make check     # lint + analyse + test
```

## DEMO-данные

После применённой схемы ClickHouse можно заполнить дашборд демонстрационными событиями:

```sh
make seed
```

Из корня репозитория то же самое доступно через `make seed-analytics`, а общий
`make seed` заполняет analytics вместе с остальными сервисами. Сидер
`AnalyticsDemoSeeder` пишет 28 регистраций, 36 заказов (21 оплачен, 9 отменён,
6 только создан) и 56 поисковых событий за последние семь дней относительно
момента запуска. Идентификаторы детерминированные (UUIDv5), а ID магазинов
совпадают с DEMO-магазинами catalog, поэтому фильтр по магазину работает с
данными остальных сервисов. Повторный запуск идемпотентен за счёт
`ReplacingMergeTree` по `event_id`. В production сидер отказывается работать.

## Production

Production-стек Analytics подключается к общему `docker-compose.yaml` в корне репозитория. Перед запуском заполните `services/analytics/.env` и подготовьте TLS-файлы `services/analytics/docker/nginx/ssl/cert.pem` и `key.pem` (каталог игнорируется git, как и у остальных сервисов).

```sh
# из корня репозитория
make prod-up
# или
docker compose up -d --build
```

Поднимаются:

- `analytics-clickhouse` — ClickHouse с volume `analytics_clickhouse_data`;
- `analytics-migrate` — one-shot применение SQL-схемы ClickHouse (`analytics:clickhouse:migrate`);
- `analytics-app` — HTTP API, стартует после успешной миграции;
- `analytics-consumer` — консьюмер `analytics.events`;
- `analytics-nginx` — внутренний TLS-прокси сервиса.

RabbitMQ — общий сервис `rabbitmq` из корневого compose. Общий `global-nginx` зависит от `analytics-nginx` и публикует API под `/analytics/api/`, переписывая его в `/api/v1/analytics/`. SPA дашборда остаётся на frontend-маршруте `/analytics`:

- `https://<host>/analytics` — SPA дашборда;
- `https://<host>/analytics/api/users|orders|search` — Analytics API.

## Переменные окружения

Обязательные в production (проверяются через `:?` в `docker-compose.prod.yaml`):

| Переменная | Назначение |
| --- | --- |
| `APP_KEY` | Ключ Laravel. |
| `APP_URL` | Публичный URL приложения. |
| `CLICKHOUSE_PASSWORD` | Пароль пользователя ClickHouse. |
| `RABBITMQ_USER`, `RABBITMQ_PASSWORD` | Доступ к RabbitMQ. |
| `JWT_PUBLIC_KEY_B64` | Base64 публичного RS256-ключа Auth Service. |

Основные необязательные переменные:

| Переменная | По умолчанию | Назначение |
| --- | --- | --- |
| `APP_ENV` | `production` | Режим приложения. |
| `APP_DEBUG` | `false` | Debug-вывод. |
| `LOG_LEVEL` | `info` | Уровень логирования. |
| `CLICKHOUSE_DATABASE` | `analytics` | Имя базы ClickHouse. |
| `CLICKHOUSE_USER` | `analytics` | Пользователь ClickHouse. |
| `CLICKHOUSE_HOST`, `CLICKHOUSE_PORT` | `analytics-clickhouse`, `8123` | Адрес ClickHouse внутри compose. |
| `RABBITMQ_VHOST` | `/` | Virtual host RabbitMQ. |
| `RABBITMQ_USER_EXCHANGE`, `RABBITMQ_ORDER_EXCHANGE`, `RABBITMQ_SEARCH_EXCHANGE` | `user.events`, `order.events`, `search.events` | Имена topic-exchange. |
| `ANALYTICS_QUEUE` | `analytics.events` | Очередь консьюмера. |
| `ANALYTICS_DLX_EXCHANGE`, `ANALYTICS_DEAD_QUEUE` | `analytics.events.dlx`, `analytics.events.dead` | DLX и dead queue. |
| `ANALYTICS_PREFETCH`, `ANALYTICS_DELIVERY_LIMIT` | `1`, `5` | Prefetch и лимит доставок. |
| `ANALYTICS_RETRY_DELAY_MS`, `ANALYTICS_RECONNECT_DELAY_MS`, `ANALYTICS_WAIT_TIMEOUT` | `500`, `1000`, `1.0` | Retry, reconnect и timeout консьюмера. |
| `JWT_ALGO` | `RS256` | Алгоритм проверки JWT. |
| `ANALYTICS_ROLES` | `analyst,admin` | Роли с доступом к API. |

В локальном compose адреса ClickHouse и RabbitMQ задаются внутри compose (`clickhouse:8123`, `rabbitmq:5672`), а `.env.example` содержит адреса для запуска команд с хоста (`127.0.0.1:8123`, `127.0.0.1:5677`).

## Схема событий

Контракты событий, обязательные поля, форматы и ограничения описаны в [docs/analytics-contracts.md](docs/analytics-contracts.md).

| Exchange | Routing key | Таблица ClickHouse |
| --- | --- | --- |
| `user.events` | `user.registered` | `user_registrations` |
| `order.events` | `order.created`, `order.paid`, `order.cancelled` | `order_events` |
| `search.events` | `search.performed` | `search_events` |

Консьюмер слушает очередь `analytics.events` (quorum) с DLX `analytics.events.dlx` и dead queue `analytics.events.dead`. Повторная доставка дедуплицируется по `event_id`; для `search.performed` детерминированный UUID v7 вычисляется из payload. Невалидные сообщения отклоняются без записи в ClickHouse. Примеры payload лежат в `tests/Fixtures/messages/`.

## API

Все эндпоинты доступны по путям `/analytics/*` (также продублированы под `/api/v1/analytics/*`):

- `GET /analytics/users` — регистрации пользователей по периодам.
- `GET /analytics/orders` — воронка заказов, конверсия и выручка.
- `GET /analytics/search` — популярные поисковые запросы и запросы без результатов.

### Аутентификация и авторизация

Требуется JWT в cookie `access_token`: подпись `RS256`, публичный ключ из `JWT_PUBLIC_KEY_B64` (base64 PEM), claims `user_id` (UUID) и `role`. Доступ разрешён только ролям `analyst` и `admin`; остальные роли получают `403`, отсутствующий или невалидный токен — `401`.

### Query-параметры

Общие для всех эндпоинтов:

- `from` (обязательный) — начало периода, ISO 8601. Дата без времени трактуется как начало UTC-дня.
- `to` (обязательный) — конец периода, ISO 8601, не раньше `from`. Дата без времени трактуется как конец UTC-дня включительно.
- `group` (опционально) — `day` (по умолчанию), `week`, `month`.
- `store_id` (опционально) — UUID магазина для фильтрации заказов и поиска.
- `limit` (опционально) — `1..100`, используется в `/analytics/search`, по умолчанию `10`.

### Ответы

`GET /analytics/users`:

```json
[
  {"period": "2026-12-01", "count": 2}
]
```

`GET /analytics/orders` (суммы в минорных единицах, валюта — `EUR`):

```json
{
  "funnel": {"created": 10, "paid": 4, "cancelled": 1},
  "conversion_rate": 40,
  "revenue": 56000,
  "paid_orders": 4,
  "average_order_value": 14000,
  "revenue_by_period": [
    {"period": "2026-12-01", "revenue": 56000, "paid_orders": 4}
  ],
  "currency": "EUR"
}
```

`GET /analytics/search`:

```json
{
  "top_queries": [{"query": "drill", "searches": 5}],
  "zero_result_queries": [{"query": "hammer", "searches": 2}]
}
```

Ошибки возвращаются с `Content-Type: application/problem+json`: `401` — нет/невалидный токен, `403` — роль без доступа, `422` — ошибки валидации параметров в поле `errors`.

## CI

GitHub Actions workflow `.github/workflows/analytics-ci.yml` запускает Pint, Larastan и PHPUnit с сервисными контейнерами ClickHouse и RabbitMQ. Тесты ClickHouse и consumer-интеграции используют эти сервисы, если они доступны; без них соответствующие тесты пропускаются.

Локальные команды те же:

```bash
php vendor/bin/pint --test
php vendor/bin/phpstan analyse --no-progress
php vendor/bin/phpunit --do-not-cache-result
```
