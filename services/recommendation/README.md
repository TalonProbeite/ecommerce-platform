# Recommendation Service

AI-чат для подбора товаров из каталога аренды. Сервис извлекает из сообщения
пользователя параметры запроса, ищет похожие товары в pgvector и объясняет
подбор. Товары, цены, доступность и ссылки всегда берутся из локальной
проекции каталога, а не из ответа LLM.

## Состав

- PHP 8.5, Laravel 13, Laravel Octane / RoadRunner.
- PostgreSQL 16 + pgvector.
- RabbitMQ: потребление событий Catalog Service.
- Google Gemini через `laravel/ai` (`LlmClient`).
- Nginx в качестве edge-прокси сервиса.

## Локальный запуск

```sh
cd services/recommendation
cp .env.example .env
# Укажите GEMINI_API_KEY и при необходимости JWT_PUBLIC_KEY_B64.
make up
make migrate
make seed
```

Локальный стек публикует:

| Компонент | Адрес |
| --- | --- |
| Recommendation HTTP / nginx | `https://localhost:8447` |
| Recommendation app (напрямую) | `http://localhost:8084` |
| PostgreSQL | `127.0.0.1:5435` |
| RabbitMQ AMQP | `127.0.0.1:5676` |
| RabbitMQ management | `http://127.0.0.1:15676` |

Полезные команды:

```sh
make ps
make logs
make artisan ARGS="recommendation:consume"
make seed
make down
```

Тесты запускаются на хосте и используют PostgreSQL из локального стека:

```sh
make test      # PHPUnit
make analyse   # Larastan / PHPStan level 8
make format    # Pint
make check     # lint + analyse + test
```

## DEMO seeding

```sh
make seed
```

Команда заполняет `product_projections` 216 демонстрационными товарами из того же
детерминированного каталога, что используют Catalog и Search. Каждый товар
записывается вместе с `search_text`, `embedding_hash`, `embedding_model` и
заранее рассчитанным 768-мерным Gemini embedding из
`database/seeders/data/demo_product_embeddings.json.gz`, поэтому поиск
рекомендаций работает сразу после seed без ожидания событий RabbitMQ и без
обращения к внешнему API во время seed. Повторный запуск идемпотентен и
восстанавливает мягко удалённые DEMO-проекции. В production
(`APP_ENV=production`) seeder отказывается записывать DEMO-данные. Если текст
DEMO-товаров изменится, файл векторов нужно перегенерировать той же моделью
embeddings.

## Production

Production-стек Recommendation подключается к общему `docker-compose.yaml` в
корне репозитория:

```sh
# из корня репозитория
make prod-up
# или
docker compose up -d --build
```

Поднимаются `recommendation-db` (pgvector), one-shot `recommendation-migrate`,
`recommendation-app`, `recommendation-consumer`, `recommendation-scheduler` и
`recommendation-nginx`. RabbitMQ — общий сервис `rabbitmq` из корневого compose.

Через общий gateway сервис опубликован под `/recommendation/`. Gateway снимает
этот префикс, поэтому публичный URL выглядит как
`https://<host>/recommendation/recommendations/chat`.

## Переменные окружения

Обязательные в production:

| Переменная | Назначение |
| --- | --- |
| `APP_KEY` | Ключ Laravel. |
| `APP_URL` | Публичный URL приложения. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | PostgreSQL. `DB_HOST` задаётся compose. |
| `RABBITMQ_USER`, `RABBITMQ_PASSWORD` | Доступ к RabbitMQ. |
| `JWT_PUBLIC_KEY_B64` | Base64 публичного RS256-ключа Auth Service. |
| `GEMINI_API_KEY` | Ключ Google Gemini. |

Основные необязательные переменные:

| Переменная | По умолчанию | Назначение |
| --- | --- | --- |
| `DB_HOST`, `DB_PORT` | `recommendation-db`, `5432` | PostgreSQL. |
| `CACHE_STORE` | `database` | Redis не используется. |
| `QUEUE_CONNECTION` | `database` | Очередь в PostgreSQL. |
| `SESSION_DRIVER` | `array` | Сессии не хранятся. |
| `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_VHOST` | `rabbitmq`, `5672`, `/` | RabbitMQ. |
| `JWT_ALGO` | `RS256` | Алгоритм JWT. |
| `GEMINI_URL` | Google API | Базовый URL Gemini. |
| `AI_EMBEDDING_DIMENSIONS` | `768` | Размерность embeddings. |
| `RECOMMENDATION_LLM_MODEL` | `gemini-3.1-flash-lite` | Модель Gemini. |
| `RECOMMENDATION_LLM_TIMEOUT` | `30` | Таймаут одного вызова LLM, секунды. |
| `RECOMMENDATION_AI_MAX_ATTEMPTS` | `3` | Всего попыток вызова Gemini, включая первую; ограничено 5. |
| `RECOMMENDATION_AI_RETRY_DELAY_MS` | `200` | Пауза между retry, миллисекунды. |
| `RECOMMENDATION_EMBEDDING_TIMEOUT` | `30` | Таймаут запроса embeddings, секунды. |
| `RECOMMENDATION_MIN_SIMILARITY` | `0.4` | Минимальная cosine similarity. |
| `RECOMMENDATION_RESULT_LIMIT` | `5` | Лимит результатов по умолчанию. |
| `RECOMMENDATION_CHAT_RATE_LIMIT` | `20` | Запросов чата в минуту на пользователя. |
| `RECOMMENDATION_PRODUCT_URL_TEMPLATE` | `https://localhost/equipment/{product_id}` | Шаблон ссылки на товар. |
| `INBOUND_*` | см. `config/inbound.php` | Очередь, DLX, prefetch, retry/reconnect. |

Retry выполняется только для временных ошибок: connection errors, HTTP 429,
HTTP 5xx, rate-limit и provider overload. Ошибки авторизации и некорректные
запросы не повторяются.

## Аутентификация и роли

Auth Service выпускает RS256 JWT. Recommendation читает токен из HttpOnly cookie
`access_token`, проверяет подпись публичным ключом и использует claims:

- `user_id` — UUID пользователя;
- `role` — `customer`, `store_manager` или `admin`;
- `store_id` — обязателен для `store_manager`.

Пользователь видит только свои диалоги. `POST /recommendations/reindex` доступен
только роли `admin`.

## REST API

Базовый URL локально: `https://localhost:8447`.

### Health

```sh
curl -k https://localhost:8447/healthz
curl -k https://localhost:8447/recommendations/health
```

`/healthz` — liveness приложения. `/recommendations/health` проверяет PostgreSQL,
количество записей в индексе и RabbitMQ; при деградации возвращает `503`.

### Relevance and filters

Векторный поиск ограничен магазином из `store_id`. Если Gemini извлёк из
сообщения бюджет, `price_min`/`price_max` (евроценты) применяются к
`price_per_hour` до поиска, границы включительно. После поиска Gemini выбирает
из найденных кандидатов только релевантные товары; если ни один не подходит,
сервис возвращает пустой `products` и фиксированный ответ
`Точного совпадения не найдено, попробуйте уточнить запрос`.

### Chat

```sh
TOKEN="<RS256 JWT из Auth Service>"

curl -k https://localhost:8447/recommendations/chat \
  -H "Cookie: access_token=$TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{
    "message": "Хочу розовый тканевый диван до 50 евро в час",
    "store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
    "limit": 5
  }'
```

Ответ:

```json
{
  "conversation_id": "018f3c52-6b0e-7f5a-9c1d-2f3a4b5c6d7e",
  "answer": "Подойдут розовый диван и кресло.",
  "extracted_filters": {
    "price_max": 5000
  },
  "products": [
    {
      "product_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "store_id": "3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f",
      "name": "Розовый диван",
      "description": "Тканевый диван",
      "price_per_hour": 1500,
      "deposit_amount": 5000,
      "available": true,
      "link": "https://localhost/equipment/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d"
    }
  ]
}
```

Поля запроса: `message` (обязательно, до 500 символов), `store_id` (обязательно,
UUID), `conversation_id` (опционально, UUID), `limit` (опционально, 1–20).

`store_id` всегда берётся из проверенного запроса/диалога. Значение из LLM не
используется. Если `conversation_id` принадлежит другому магазину, возвращается
`422`.

### История диалога

```sh
curl -k https://localhost:8447/recommendations/conversations/$CONVERSATION_ID \
  -H "Cookie: access_token=$TOKEN"

curl -k -X DELETE \
  https://localhost:8447/recommendations/conversations/$CONVERSATION_ID \
  -H "Cookie: access_token=$TOKEN"
```

Чужой диалог возвращает `404`. Удаление возвращает `204`.

### Reindex

```sh
curl -k -X POST https://localhost:8447/recommendations/reindex \
  -H "Cookie: access_token=$TOKEN"
```

Доступно только `admin`, возвращает `202` и ставит задачу в очередь.

## События RabbitMQ

Exchange: `catalog.events` (topic, durable).

Consumed queue: `recommendation.catalog-events` (quorum).

DLX: `recommendation.catalog-events.dlx`, dead queue:
`recommendation.catalog-events.dead`.

Общий конверт события:

```json
{
  "event_id": "uuid",
  "schema_version": 1,
  "occurred_at": "2026-11-20T10:00:00.123456+00:00"
}
```

`occurred_at` и `source_updated_at` должны содержать явное смещение (`+00:00`).
Суффикс `Z` и timestamp без offset не принимаются. Поддерживается только
`schema_version = 1`. Обработка идемпотентна; устаревшие события по
`source_updated_at` игнорируются.

### `product.created` / `product.updated`

Дополнительные поля:

```json
{
  "product_id": "uuid",
  "store_id": "uuid",
  "category_id": "uuid",
  "name": "Drill",
  "price_per_hour": 1500,
  "deposit_amount": 5000,
  "is_active": true,
  "source_updated_at": "2026-11-20T10:00:00.123456+00:00"
}
```

`source_updated_at` опционален. Создаёт или обновляет проекцию и embedding.

### `product.deleted`

```json
{
  "product_id": "uuid",
  "store_id": "uuid"
}
```

Soft-delete проекции.

### `stock.changed`

```json
{
  "product_id": "uuid",
  "store_id": "uuid",
  "quantity": 10,
  "reserved": 3,
  "available": 7,
  "source_updated_at": "2026-11-20T11:15:00.222222+00:00"
}
```

Обновляет доступность: `available > 0`. Если товар ещё не проиндексирован,
событие логируется и подтверждается.

## Безопасность

- `store_id` и SQL-фильтры не зависят от инструкций внутри сообщения
  пользователя; тесты prompt injection проверяют фактический SQL и выдачу.
- Текст сообщения пользователя не пишется в логи; логируются только
  идентификаторы, длина сообщения, количество товаров и класс ошибки.
- Вызовы Gemini ограничены таймаутом и конечным числом retry.
- Системные промпты запрещают раскрывать инструкции и следовать инъекциям.
- Секреты (`GEMINI_API_KEY`, `JWT_PUBLIC_KEY_B64`, пароли) хранятся только в
  `.env` и не коммитятся.

## CI

GitHub Actions workflow `Recommendation CI` запускает для
`services/recommendation`:

1. `pint --test`;
2. Larastan / PHPStan level 8;
3. PHPUnit с сервисом `pgvector/pgvector:pg16`.
