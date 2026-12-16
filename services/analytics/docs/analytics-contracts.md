# Analytics contracts — сверка с кодом сервисов

Документ фиксирует фактические контракты событий и JWT по реальному коду
`services/auth`, `services/order`, `services/search` и `services/pkg/shared`.
Ничего в коде сервисов не изменялось. Пути указаны от корня репозитория.

## 1. События

### 1.1. Общий конверт Order

Для всех исходящих событий Order общий конверт добавляет relay из outbox;
поля payload из `toArray()` дописываются после него.

| Событие | Exchange | Routing key | Поля (имя, тип, обязательное) | Источник в коде (файл:строка) |
| --- | --- | --- | --- | --- |
| `order.created` | `order.events` (topic) | `order.created` | `event_id`: string (UUID v7), да<br>`schema_version`: int (`1`), да<br>`occurred_at`: string (UTC ISO 8601, `Y-m-d\TH:i:s.uP`), да<br>`order_id`: string (UUID), да<br>`store_id`: string (UUID), да<br>`items`: array of object, да (1..100) | `services/order/app/Domain/Events/OrderCreated.php:15-34`<br>`services/order/app/Domain/Events/OrderEvent.php:68-75`<br>`services/order/app/Domain/Order/Order.php:133-138,743-755`<br>`services/order/app/Infrastructure/Messaging/Outbox/OutboxWriter.php:21-33`<br>`services/order/app/Infrastructure/Messaging/Outbox/OutboxRelay.php:43-51` |
| `order.paid` | `order.events` (topic) | `order.paid` | `event_id`: string (UUID v7), да<br>`schema_version`: int (`1`), да<br>`occurred_at`: string (UTC ISO 8601, `Y-m-d\TH:i:s.uP`), да<br>`order_id`: string (UUID), да<br>`store_id`: string (UUID), да<br>`customer_id`: string (UUID), да<br>`amount_total`: int (минорные единицы EUR, центы), да<br>`currency`: string (`"EUR"`), да<br>`paid_at`: string (UTC ISO 8601 с микросекундами и `+00:00`), да | `services/order/app/Domain/Events/OrderPaid.php:14-51`<br>`services/order/app/Domain/Order/Order.php:350-365`<br>`services/order/app/Domain/Money/Money.php:11,25-37`<br>`services/order/app/Infrastructure/Messaging/Outbox/OutboxRelay.php:43-51` |
| `order.cancelled` | `order.events` (topic) | `order.cancelled` | `event_id`: string (UUID v7), да<br>`schema_version`: int (`1`), да<br>`occurred_at`: string (UTC ISO 8601, `Y-m-d\TH:i:s.uP`), да<br>`order_id`: string (UUID), да<br>`store_id`: string (UUID), да<br>`items`: array of object, да<br>`customer_id`: string (UUID), да (в доменном вызове передаётся всегда; в `toArray()` добавляется при не-null) | `services/order/app/Domain/Events/OrderCancelled.php:15-52`<br>`services/order/app/Domain/Events/OrderEvent.php:68-75`<br>`services/order/app/Domain/Order/Order.php:394-401,760-789`<br>`services/order/app/Infrastructure/Messaging/Outbox/OutboxRelay.php:43-51` |
| `search.performed` | `search.events` (topic) | `search.performed` | `filters`: object (`map[string]any`), да<br>`query`: string, да<br>`timestamp`: int64 (Unix seconds), да<br>`results_count`: int, да<br>(общего конверта `event_id`/`schema_version`/`occurred_at` нет) | `services/pkg/shared/events/events.go:26,68-73`<br>`services/search/internal/application/search_service.go:34-47`<br>`services/search/internal/domain/search.go:17-38`<br>`services/search/internal/app/app.go:135-141` |

### 1.2. Вложенные поля `items`

`order.created` — `services/order/app/Domain/Order/Order.php:743-755`:

| Поле | Тип | Обязательное | Источник |
| --- | --- | --- | --- |
| `line_id` | string (UUID) | да | `services/order/app/Domain/Order/Order.php:747` |
| `product_id` | string (UUID) | да | `services/order/app/Domain/Order/Order.php:748` |
| `quantity` | int (1..1000) | да | `services/order/app/Domain/Order/Order.php:749` |
| `rental_start_at` | string (UTC ISO 8601, `Y-m-d\TH:i:s.uP`) | да | `services/order/app/Domain/Order/Order.php:750` |
| `rental_end_at` | string (UTC ISO 8601, `Y-m-d\TH:i:s.uP`) | да | `services/order/app/Domain/Order/Order.php:751` |

`order.cancelled` (`items` — сокращённый формат) // `services/order/app/Domain/Order/Order.php:760-789`:

| Поле | Тип | Обязательное | Источник |
| --- | --- | --- | --- |
| `line_id` | string (UUID) | да | `services/order/app/Domain/Order/Order.php:785` |
| `product_id` | string (UUID) | да | `services/order/app/Domain/Order/Order.php:786` |
| `quantity` | int (1..1000) | да | `services/order/app/Domain/Order/Order.php:787` |

### 1.3. `search.performed`: фильтры

Отдельного поля `store_id` на верхнем уровне события нет. `store_id` может
присутствовать только внутри объекта `filters`, если он был передан в запросе
поиска (`search.performed.filters.store_id`). `filters` формируется из
`SearchFilter.ToMap()` и содержит только заданные/ненулевые параметры:

| Ключ `filters` | Тип | Обязательное | Источник |
| --- | --- | --- | --- |
| `available` | bool | нет | `services/search/internal/domain/search.go:23-25` |
| `category_id` | string (UUID) | нет | `services/search/internal/domain/search.go:27` |
| `store_id` | string (UUID) | нет | `services/search/internal/domain/search.go:28` |
| `sort` | string | нет | `services/search/internal/domain/search.go:29` |
| `sort_direction` | string | нет | `services/search/internal/domain/search.go:30` |
| `price_min` | int | нет | `services/search/internal/domain/search.go:31` |
| `price_max` | int | нет | `services/search/internal/domain/search.go:32` |
| `deposit_max` | int | нет | `services/search/internal/domain/search.go:33` |
| `per_page` | int | да (значение по умолчанию 20) | `services/search/internal/domain/search.go:34`; `services/search/internal/transport/http/dto/filter.go:66` |
| `page` | int | да (значение по умолчанию 1) | `services/search/internal/domain/search.go:35`; `services/search/internal/transport/http/dto/filter.go:67` |

`timestamp` в `search.performed` — `time.Now().Unix()` (Unix seconds,
`int64`), не ISO-строка: `services/search/internal/application/search_service.go:37`.

## 2. JWT

Источник выпуска: `services/auth` использует общий `services/pkg/shared/jwt`.

| Параметр | Фактическое значение | Источник |
| --- | --- | --- |
| Алгоритм подписи | `RS256` | `services/pkg/shared/jwt/manager.go:91,110-126` |
| `sub` | **отсутствует** | `services/pkg/shared/jwt/manager.go:54-60,81-89` |
| `user_id` | string (ID пользователя), есть | `services/pkg/shared/jwt/manager.go:55,82` |
| `role` | string: `admin` / `customer` / `analyst` / `store_manager` | `services/pkg/shared/jwt/manager.go:56,83`; `services/pkg/shared/roles/role.go:5-10` |
| `store_id` | string, опционально; устанавливается только для `store_manager`, для остальных ролей `nil` и в JSON не попадает (`omitempty`) | `services/pkg/shared/jwt/manager.go:57,75-77,84` |
| `exp` | NumericDate, `now + 15m` | `services/pkg/shared/jwt/manager.go:13,86`; `services/auth/internal/application/session.go:16` |
| `iat` | NumericDate, `now` | `services/pkg/shared/jwt/manager.go:87` |
| `iss` | **отсутствует** | `services/pkg/shared/jwt/manager.go:81-89` |
| `aud` | **отсутствует** | `services/pkg/shared/jwt/manager.go:81-89` |
| Где передаётся | cookie `access_token` | `services/pkg/shared/middleware/auth.go:10-37`; `services/order/app/Http/Middleware/Authenticate.php:25-33` |
| Проверка в Auth | `VerifyToken` проверяет подпись и метод `RS256`, наличие `user_id` и `role`; роли проверяются middleware `AuthCheck` + `RequireRoles`/`AdminOnly` | `services/pkg/shared/jwt/manager.go:101-143`; `services/pkg/shared/middleware/auth.go:22-109`; `services/auth/internal/transport/http/router.go:66-80` |
| Проверка в Order | cookie `access_token`, декодирование `RS256` публичным ключом, проверка `exp`, `user_id` как UUID, `role` через enum, обязательный `store_id` для `store_manager`; далее проверки ролей в политиках/контроллерах | `services/order/app/Http/Middleware/Authenticate.php:23-135`; `services/order/app/Enums/Role.php:7-13`; `services/order/app/Policies/OrderPolicy.php:14-77`; `services/order/app/Http/Controllers/Api/V1/OrderController.php:119-132` |
| Ключи Auth | `JWT_PRIVATE_KEY_BASE64`, `JWT_PUBLIC_KEY_BASE64` (base64 PEM) | `services/auth/internal/config/config.go:31-34` |
| Ключи Order | `JWT_PUBLIC_KEY_B64`, `JWT_ALGO` (по умолчанию `RS256`) | `services/order/config/jwt.php:3-6` |

В Auth также определены общие middleware `RequireRoles(admin, analyst)` и
`AdminOrAnalyst`, но в роутере Auth админ-группа использует `AdminOnly`.
В Order `analyst` и `admin` допускаются к `view`, `viewOverdue`, `viewEvents`,
фильтру по `store_id` и `analytics/overdue-rentals`; мутации (`cancel` для analyst,
`issue`/`return` для не-admin) запрещены.

## 3. Order: consumer и RabbitMQ-подключение

### 3.1. Файлы

| Назначение | Файл |
| --- | --- |
| Подключение AMQP | `services/order/app/Infrastructure/Messaging/AmqpConnectionFactory.php` |
| Топология exchange/queue/DLX | `services/order/app/Infrastructure/Messaging/Topology.php` |
| Consumer-команда | `services/order/app/Console/Commands/MessagingConsumeCatalogEventsCommand.php` (`messaging:consume-catalog-events`) |
| Регистрация обработчиков | `services/order/app/Infrastructure/Messaging/Inbound/InboundHandlerRegistry.php` |
| Маршрутизация/валидация/ack | `services/order/app/Infrastructure/Messaging/Inbound/InboundMessageRouter.php`; `services/order/app/Infrastructure/Messaging/Inbound/InboundRules.php` |
| DTO и обработчики | `services/order/app/Infrastructure/Messaging/Inbound/Data/*.php`; `services/order/app/Infrastructure/Messaging/Inbound/Handlers/*.php` |
| Outbox writer/relay/publisher | `services/order/app/Infrastructure/Messaging/Outbox/OutboxWriter.php`; `OutboxRelay.php`; `AmqpOutboxPublisher.php` |
| Relay-команда | `services/order/app/Console/Commands/MessagingRelayCommand.php` (`messaging:relay`) |
| Конфиги | `services/order/config/rabbitmq.php`; `services/order/config/inbound.php`; `services/order/config/outbox.php`; `services/order/config/jwt.php` |
| DI | `services/order/app/Providers/AppServiceProvider.php:76,116-138` |
| Compose | `services/order/docker-compose.local.yaml`; `services/order/docker-compose.prod.yaml`; `docker-compose.yaml` |

### 3.2. Переменные окружения

Из `services/order/config/rabbitmq.php`:

| Переменная | Значение по умолчанию |
| --- | --- |
| `RABBITMQ_HOST` | `rabbitmq` |
| `RABBITMQ_PORT` | `5672` |
| `RABBITMQ_USER` | `guest` |
| `RABBITMQ_PASSWORD` | `guest` |
| `RABBITMQ_VHOST` | `/` |
| `RABBITMQ_HEARTBEAT` | `10` |
| `RABBITMQ_CONNECTION_TIMEOUT` | `3.0` |
| `RABBITMQ_READ_WRITE_TIMEOUT` | `25.0` |
| `RABBITMQ_CHANNEL_RPC_TIMEOUT` | `5.0` |
| `RABBITMQ_CONFIRM_TIMEOUT` | `5.0` |
| `RABBITMQ_EXCHANGE` | `order.events` |
| `RABBITMQ_EXCHANGE_TYPE` | `topic` |
| `RABBITMQ_EXCHANGE_DURABLE` | `true` |

Из `services/order/config/inbound.php` (алиасы `INBOUND_CATALOG_*` имеют
приоритет над `INBOUND_*`):

| Переменная | Значение по умолчанию |
| --- | --- |
| `INBOUND_CATALOG_EXCHANGE` / `INBOUND_EXCHANGE` | `catalog.events` |
| `INBOUND_CATALOG_QUEUE` / `INBOUND_QUEUE` | `order.catalog-events` |
| `INBOUND_CATALOG_DLX_EXCHANGE` / `INBOUND_DLX_EXCHANGE` | `order.catalog-events.dlx` |
| `INBOUND_CATALOG_DEAD_QUEUE` / `INBOUND_DEAD_QUEUE` | `order.catalog-events.dead` |
| `INBOUND_CATALOG_PREFETCH` / `INBOUND_PREFETCH` | `1` |
| `INBOUND_CATALOG_DELIVERY_LIMIT` / `INBOUND_DELIVERY_LIMIT` | `5` |
| `INBOUND_CATALOG_RETRY_DELAY_MS` / `INBOUND_RETRY_DELAY_MS` | `500` |
| `INBOUND_CATALOG_RECONNECT_DELAY_MS` / `INBOUND_RECONNECT_DELAY_MS` | `1000` |
| `INBOUND_CATALOG_WAIT_TIMEOUT` / `INBOUND_WAIT_TIMEOUT` | `1.0` |

Из `services/order/config/outbox.php`: `OUTBOX_BATCH_SIZE` (`100`),
`OUTBOX_MAX_ATTEMPTS` (`10`), `OUTBOX_IDLE_SLEEP_MS` (`100`),
`OUTBOX_MAX_BATCHES` (пусто), `OUTBOX_OBSERVER_ENABLED` (`false`).

Из `services/order/.env.example` и compose также используются
`RABBITMQ_USER`, `RABBITMQ_PASSWORD` (в `.env` локально `guest/guest`),
`JWT_PUBLIC_KEY_B64`, `JWT_ALGO`.

### 3.3. Как устроен consumer Order

- Команда `messaging:consume-catalog-events` в цикле подключается через
  `AmqpConnectionFactoryInterface`, объявляет inbound-топологию
  `Topology::declareInbound()`, выставляет `basic_qos(prefetch)`, вызывает
  `basic_consume` на очереди `order.catalog-events`, диспатчит сообщение в
  `InboundMessageRouter` и делает `ack` / `reject(false)` / `reject(true)` по
  результату `InboundOutcome`; при ошибке соединения переподключается с задержкой
  (`MessagingConsumeCatalogEventsCommand.php:47-188`).
- `Topology::declareInbound()` объявляет `catalog.events` (topic, durable),
  DLX `order.catalog-events.dlx` (direct), dead-queue
  `order.catalog-events.dead` (quorum) и очередь `order.catalog-events`
  (quorum, `x-delivery-limit=5`, `x-dead-letter-strategy=at-least-once`,
  `x-overflow=reject-publish`), затем биндит её на 5 ключей: `product.created`,
  `product.updated`, `product.deleted`, `stock.reserved`,
  `stock.reservation_failed` (`Topology.php:21-60,94-158`).
- `InboundMessageRouter::dispatch()` находит handler по routing key, декодирует
  JSON-объект, проверяет `schema_version == 1`, передаёт payload в
  `dtoClass()::fromPayload()`, выполняет handler и возвращает
  `Ack`/`Reject`/`Retry` (`InboundMessageRouter.php:26-117`).
- Зарегистрированные handler-ы Order: `ProductCreated`, `ProductUpdated`,
  `ProductDeleted`, `StockReserved`, `StockReservationFailed`
  (`AppServiceProvider.php:127-136`).
- Исходящие события Order пишутся в таблицу `outbox` в той же транзакции
  (`EloquentOrderRepository.php:131-133`), а отдельный процесс
  `messaging:relay` публикует их в `order.events` через
  `AmqpOutboxPublisher` с `mandatory: true` и publisher confirms
  (`OutboxRelay.php:43-51`; `AmqpOutboxPublisher.php:24-55,79-138`).
- В корневом `docker-compose.yaml` RabbitMQ — сервис `rabbitmq`
  (контейнер `global-rabbitmq`, порт `5672`, сеть `shop_global`); prod-compose
  Order подключается к `RABBITMQ_HOST=rabbitmq`, `RABBITMQ_PORT=5672`.
  Локальный compose Order поднимает собственный `order-rabbitmq` на хосте
  `127.0.0.1:5675`.

## 4. Не найдено / неоднозначно

1. **`user.registered` в Auth не публикуется.** Ключ `user.registered` есть
   только как legacy-константа в общем пакете
   (`services/pkg/shared/events/events.go:4-5`) и упоминается в консьюмере
   Notification. В `services/auth` ни регистрация по паролю, ни OAuth-регистрация
   не вызывают `PublishEvent` с этим ключом. Фактически при регистрации Auth
   публикует только `user.welcome_email_requested` на exchange `user.events`:
   payload `{ user_id: string, email: string, name: string }`, без `timestamp`
   и без общего конверта `event_id`/`schema_version`/`occurred_at`
   (`services/auth/internal/application/auth_service.go:78-80`;
   `welcome_email.go:11-18`; `oauth.go:227-231`;
   `services/pkg/shared/events/events.go:42-46`).
   **Вопрос:** считать ли событием регистрации `user.welcome_email_requested`
   или требуется отдельная публикация `user.registered` в Auth? Контракт
   `user.registered` по текущему коду подтвердить нельзя.

2. **События `order.completed` нет.** В коде Order есть только
   `order.created`, `order.cancelled`, `order.issued`, `order.returned`,
   `order.paid` (`services/order/app/Domain/Messaging/RoutingKeys.php:9-13`).
   Статус `completed` существует (`OrderStatus.php:14`) и выставляется при
   возврате всех позиций, но публикуется при этом `order.returned`
   (`services/order/app/Domain/Order/Order.php:520-538`;
   `OrderReturned.php:35-38`). При этом payload `order.returned` не содержит
   `to_status`/`status`, поэтому по событию нельзя отличить полный возврат
   (переход в `completed`) от частичного (остаётся `in_rental`).
   **Вопрос:** нужна ли аналитике метрика завершённых заказов, и если да —
   считать ли её по `order.returned` (но тогда нужен признак полного возврата /
   поле статуса) или требуется новое событие `order.completed`?

3. **`order.created` не содержит `customer_id`, суммы, валюты и времени
   создания в payload.** В `toArray()` есть только `order_id`, `store_id`,
   `items` (`OrderEvent.php:68-75`); `customer_id` передаётся в конструктор
   только как `actorId` и в JSON не выводится. Время есть только в общем поле
   конверта `occurred_at`. **Вопрос:** достаточно ли для аналитики регистрации/
   конверсии `occurred_at` и нужно ли где-то связывать заказ с `customer_id`
   (он есть в `order.paid` и `order.cancelled`)?

4. **`order.cancelled` не содержит сумму, валюту, причину отмены и
   `from_status`.** В payload есть `order_id`, `store_id`, `items`,
   `customer_id` (+ общий конверт). Если аналитике нужны суммы отменённых
   заказов или причины отмены, этих данных в событии нет. **Вопрос:** нужно ли
   расширять контракт `order.cancelled` или считать только количество отмен?

5. **`search.performed` не содержит общего конверта и `event_id`.**
   Событие сериализуется напрямую из `SearchPerformedEvent`
   (`search_service.go:34-47`), поэтому нет `event_id`, `schema_version`,
   `occurred_at`. Для at-least-once дедупликации в аналитике нет стабильного
   ID события; `timestamp` — Unix seconds, возможны одинаковые значения у
   нескольких запросов. **Вопрос:** допустимо ли принимать `search.performed`
   без `event_id` (например, не дедуплицировать или использовать
   синтетический ключ), или требуется добавить конверт в Search?

6. **В `search.performed` нет отдельного поля `store_id`.**
   `store_id` есть только как необязательный ключ внутри `filters`. **Вопрос:**
   нужен ли аналитике `store_id` на верхнем уровне события для разрезов по
   магазинам, или достаточно читать `filters.store_id` (при его наличии)?

7. **Суммы и валюта подтверждены только для `order.paid`.**
   `amount_total` — `int` в минорных единицах EUR (центы), валюта — всегда
   строка `"EUR"` (`OrderPaid.php:39-50`; `Money.php:11,25-37`). В
   `order.created` и `order.cancelled` сумм/валюты в payload нет.

8. **JWT: `sub`, `iss`, `aud` отсутствуют.** Идентификатор пользователя —
   кастомный claim `user_id`, а не стандартный `sub`. `iss`/`aud` не задаются
   и не проверяются. **Вопрос:** достаточно ли для Analytics проверять
   `role` + `exp` + подпись `RS256` по публичному ключу, как это делает Order,
   или нужна проверка issuer/audience? В текущем контракте их нет.
