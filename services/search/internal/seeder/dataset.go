package seeder

import (
	"crypto/sha1" //nolint:gosec // UUIDv5 is defined in terms of SHA-1.
	"encoding/hex"
	"fmt"
	"shop/search/internal/domain"
	"strings"
)

// The dataset is generated in code so the seeder does not depend on external
// APIs, committed dumps, or the Catalog service being reachable. Identifiers
// use the same UUIDv5 namespace and keys as the catalog DEMO seeder, so search
// documents reference the same stores, categories, and products.
const (
	demoSeedNamespace = "https://rentify.example/demo/catalog/v1/"
)

var uuidNamespaceBytes = [16]byte{
	0x6b, 0xa7, 0xb8, 0x11, 0x9d, 0xad, 0x11, 0xd1,
	0x80, 0xb4, 0x00, 0xc0, 0x4f, 0xd4, 0x30, 0xc8,
}

type demoStore struct {
	key      string
	name     string
	location string
}

type demoCategory struct {
	store         string
	key           string
	name          string
	items         []string
	pricePerHour  int
	depositAmount int
}

var demoStores = []demoStore{
	{key: "studio", name: "DEMO Студия", location: "Демонстрационная площадка — центр"},
	{key: "digital", name: "DEMO Цифровая мастерская", location: "Демонстрационная площадка — север"},
	{key: "workshop", name: "DEMO Инструментальная", location: "Демонстрационная площадка — юг"},
}

var demoCategories = []demoCategory{
	{
		store:         "studio",
		key:           "photo-video",
		name:          "Фото/видео",
		pricePerHour:  18000,
		depositAmount: 40000,
		items:         []string{"Камера", "Видеокамера", "Экшн-камера", "Штатив", "Стабилизатор", "Суфлёр"},
	},
	{
		store:         "studio",
		key:           "lenses",
		name:          "Объективы",
		pricePerHour:  10000,
		depositAmount: 20000,
		items: []string{
			"Объектив широкоугольный",
			"Объектив портретный",
			"Объектив макро",
			"Объектив зум",
			"Объектив фикс",
			"Объектив универсальный",
		},
	},
	{
		store:         "studio",
		key:           "lighting",
		name:          "Освещение",
		pricePerHour:  5000,
		depositAmount: 6000,
		items: []string{
			"Светодиодная панель",
			"Софтбокс",
			"Цветной светильник",
			"Стойка для света",
			"Отражатель",
			"Импульсная вспышка",
		},
	},
	{
		store:         "studio",
		key:           "sound",
		name:          "Звук",
		pricePerHour:  7000,
		depositAmount: 10000,
		items: []string{
			"Микрофон для интервью",
			"Петличный микрофон",
			"Аудиорекордер",
			"Микшер",
			"Студийный микрофон",
			"Поп-фильтр",
		},
	},
	{
		store:         "digital",
		key:           "computers",
		name:          "Компьютеры",
		pricePerHour:  15000,
		depositAmount: 50000,
		items:         []string{"Ноутбук", "Рабочая станция", "Монитор", "Док-станция", "Клавиатура", "Веб-камера"},
	},
	{
		store:         "digital",
		key:           "projectors",
		name:          "Проекторы",
		pricePerHour:  12000,
		depositAmount: 25000,
		items: []string{
			"Проектор",
			"Проекционный экран",
			"Медиаплеер",
			"Крепление для проектора",
			"Кабель HDMI",
			"Презентер",
		},
	},
	{
		store:         "digital",
		key:           "sound",
		name:          "Звук",
		pricePerHour:  5000,
		depositAmount: 10000,
		items: []string{
			"Наушники",
			"Портативная колонка",
			"Саундбар",
			"Аудиоинтерфейс",
			"Стойка для акустики",
			"Кабель XLR",
		},
	},
	{
		store:         "digital",
		key:           "mobile-testing",
		name:          "Смартфоны для тестирования",
		pricePerHour:  8000,
		depositAmount: 15000,
		items: []string{
			"Смартфон",
			"Планшет",
			"Чехол для теста",
			"Держатель для смартфона",
			"Кабель зарядки",
			"Тестовый адаптер",
		},
	},
	{
		store:         "workshop",
		key:           "tools",
		name:          "Инструменты",
		pricePerHour:  4000,
		depositAmount: 5000,
		items: []string{
			"Дрель",
			"Шуруповёрт",
			"Перфоратор",
			"Электролобзик",
			"Шлифовальная машина",
			"Лазерный уровень",
		},
	},
}

var demoVariants = []string{"Стандарт", "Компакт", "Профи", "Люкс"}

// Store is a DEMO store row from the shared catalog dataset.
type Store struct {
	ID       string
	Name     string
	Location string
}

// Category is a DEMO category row from the shared catalog dataset.
type Category struct {
	ID      string
	StoreID string
	Name    string
	Slug    string
}

// Product is a DEMO product row from the shared catalog dataset.
type Product struct {
	ID            string
	StoreID       string
	CategoryID    string
	Name          string
	Slug          string
	PricePerHour  int
	DepositAmount int
	StockQuantity int
	StockReserved int
	IsActive      bool
}

// Dataset is the deterministic DEMO catalog used by the search seeder.
type Dataset struct {
	Stores     []Store
	Categories []Category
	Products   []Product
}

// DemoDataset builds the same DEMO catalog as the Catalog service.
type DemoDataset struct{}

// NewDemoDataset returns a generator for the shared DEMO catalog.
func NewDemoDataset() *DemoDataset {
	return &DemoDataset{}
}

// Make returns the deterministic DEMO catalog.
func (d *DemoDataset) Make() Dataset {
	storeIDs := make(map[string]string, len(demoStores))
	stores := make([]Store, 0, len(demoStores))

	for _, store := range demoStores {
		id := uuid5("store/" + store.key)
		storeIDs[store.key] = id
		stores = append(stores, Store{
			ID:       id,
			Name:     store.name,
			Location: store.location,
		})
	}

	categoryIDs := make(map[string]string, len(demoCategories))
	categories := make([]Category, 0, len(demoCategories))

	for _, category := range demoCategories {
		key := category.store + "/" + category.key
		id := uuid5("category/" + key)
		categoryIDs[key] = id
		categories = append(categories, Category{
			ID:      id,
			StoreID: storeIDs[category.store],
			Name:    "DEMO " + category.name,
			Slug:    "demo-" + category.key,
		})
	}

	products := make([]Product, 0, len(demoCategories)*6*len(demoVariants))

	for _, category := range demoCategories {
		key := category.store + "/" + category.key
		position := 0

		for itemIndex, item := range category.items {
			for variantIndex, variant := range demoVariants {
				position++

				products = append(products, Product{
					ID:            uuid5(fmt.Sprintf("product/%s/%d", key, position)),
					StoreID:       storeIDs[category.store],
					CategoryID:    categoryIDs[key],
					Name:          "DEMO " + item + " " + variant,
					Slug:          fmt.Sprintf("demo-%s-%02d", category.key, position),
					PricePerHour:  category.pricePerHour + variantIndex*500,
					DepositAmount: category.depositAmount + variantIndex*1000,
					StockQuantity: 2 + ((itemIndex + variantIndex) % 7),
					StockReserved: 0,
					IsActive:      true,
				})
			}
		}
	}

	return Dataset{
		Stores:     stores,
		Categories: categories,
		Products:   products,
	}
}

// Document converts a DEMO product into the document shape used by the search index.
// The main image URL points at the same deterministic object the Catalog seeder
// writes for the product's first (main) DEMO image.
func (p *Product) Document(createdAt int64, mediaBaseURL string) domain.Product {
	return domain.Product{
		ID:           p.ID,
		Name:         p.Name,
		CategoryID:   p.CategoryID,
		StoreID:      p.StoreID,
		Price:        p.PricePerHour,
		Deposit:      p.DepositAmount,
		Available:    p.StockQuantity-p.StockReserved > 0,
		IsActive:     p.IsActive,
		MainImageURL: p.mainImageURL(mediaBaseURL),
		CreatedAt:    createdAt,
	}
}

func (p *Product) mainImageURL(mediaBaseURL string) string {
	namespace, ok := parseUUID(p.ID)
	if !ok {
		return ""
	}

	imageID := uuid5WithNamespace(namespace, "demo-image/0")
	objectKey := fmt.Sprintf("stores/%s/products/%s/%s.png", p.StoreID, p.ID, imageID)

	return strings.TrimRight(mediaBaseURL, "/") + "/" + objectKey
}

func uuid5(key string) string {
	return uuid5WithNamespace(uuidNamespaceBytes, demoSeedNamespace+key)
}

func uuid5WithNamespace(namespace [16]byte, name string) string {
	hash := sha1.New() //nolint:gosec // UUIDv5 is defined in terms of SHA-1.
	_, _ = hash.Write(namespace[:])
	_, _ = hash.Write([]byte(name))

	sum := hash.Sum(nil)
	sum[6] = (sum[6] & 0x0f) | 0x50
	sum[8] = (sum[8] & 0x3f) | 0x80

	return fmt.Sprintf(
		"%x-%x-%x-%x-%x",
		sum[0:4],
		sum[4:6],
		sum[6:8],
		sum[8:10],
		sum[10:16],
	)
}

func parseUUID(value string) ([16]byte, bool) {
	var namespace [16]byte

	cleaned := strings.ReplaceAll(value, "-", "")
	if len(cleaned) != 32 {
		return namespace, false
	}

	decoded, err := hex.DecodeString(cleaned)
	if err != nil {
		return namespace, false
	}

	copy(namespace[:], decoded)

	return namespace, true
}
