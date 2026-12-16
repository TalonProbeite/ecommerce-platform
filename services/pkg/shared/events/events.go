package events

const (
	// Legacy keys remain supported until all producers and queued deliveries migrate.
	UserRegisteredEventKey             = "user.registered"
	UserEmailVerifiedEventKey          = "user.email_verified"
	EmailVerificationRequestedEventKey = "user.email_verification_requested"
	WelcomeEmailRequestedEventKey      = "user.welcome_email_requested"
	EmailChangedEventKey               = "user.email_changed"
	OrderPaidEventKey                  = "order.paid"
	OrderConfirmedEventKey             = "order.confirmed"
	OrderCancelledEventKey             = "order.cancelled"
)

const (
	ProductCreatedEventKey  = "product.created"
	ProductUpdatedEventKey  = "product.updated"
	ProductDeletedEventKey  = "product.deleted"
	ProductImageAddedKey    = "product.image.added"
	ProductImageUpdatedKey  = "product.image.updated"
	CategoryCreatedEventKey = "category.created"
	CategoryUpdatedEventKey = "category.updated"
	CategoryDeletedEventKey = "category.deleted"
	StockChangedEventKey    = "stock.changed"

	SearchPerformedEventKey = "search.performed"
)

const (
	EmailVerificationSubject = "Verify your email"
	WelcomeEmailSubject      = "Welcome aboard"
	OrderPaidSubject         = "Payment confirmed"
	OrderConfirmedSubject    = "Order confirmed"
	OrderCancelledSubject    = "Order canceled"
)

type EmailVerificationRequestedEvent struct {
	UserID string `json:"user_id"`
	Email  string `json:"email"`
	Code   string `json:"code"`
}
type WelcomeEmailRequestedEvent struct {
	UserID string `json:"user_id"`
	Email  string `json:"email"`
	Name   string `json:"name"`
}
type EmailChangedEvent struct {
	UserID string `json:"user_id"`
	Email  string `json:"email"`
}
type OrderPaidEvent struct {
	OrderID    string  `json:"order_id"`
	CustomerID string  `json:"customer_id"`
	Email      string  `json:"email"`
	Amount     float64 `json:"amount"`
}
type OrderConfirmedEvent struct {
	OrderID    string `json:"order_id"`
	CustomerID string `json:"customer_id"`
	Email      string `json:"email"`
}
type OrderCancelledPayload struct {
	OrderID    string `json:"order_id"`
	CustomerID string `json:"customer_id"`
	Email      string `json:"email"`
	Reason     string `json:"reason"`
}
type SearchPerformedEvent struct {
	Filters      map[string]any `json:"filters"`
	Query        string         `json:"query"`
	Timestamp    int64          `json:"timestamp"`
	ResultsCount int            `json:"results_count"`
}

const (
	RoutingKeyUserRoleChanged = "user.role_changed"
	RoutingKeyUserBanned      = "user.banned"
)

type UserRoleChangedEvent struct {
	UserID    string `json:"user_id"`
	AdminID   string `json:"admin_id"`
	NewRole   string `json:"new_role"`
	Timestamp int64  `json:"timestamp"`
}

type UserBannedEvent struct {
	UserID    string `json:"user_id"`
	AdminID   string `json:"admin_id"`
	IsBanned  bool   `json:"is_banned"`
	Timestamp int64  `json:"timestamp"`
}
