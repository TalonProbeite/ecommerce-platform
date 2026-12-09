package config

import (
	"errors"
	"os"
	"time"

	"github.com/ilyakaznacheev/cleanenv"
	"github.com/joho/godotenv"
)

type RabbitConfig struct {
	RabbitURL string `env:"RABBITMQ_URL" env-default:"amqp://guest:guest@auth-rabbitmq:5672/"`
}

type AppConfig struct {
	Port            string        `env:"APP_PORT" env-default:"8080"`
	Env             string        `env:"APP_ENV" env-default:"local"`
	ShutdownTimeout time.Duration `env:"SHUTDOWN_TIMEOUT" env-default:"10s"`
}

type MeilisearchConfig struct {
	MeiliURL string `env:"MEILI_URL" env-required:"true"`
	APIKey   string `env:"MEILI_API_KEY" env-required:"true"`
}

type Config struct {
	Meili  MeilisearchConfig
	Rabbit RabbitConfig
	App    AppConfig
}

func MustLoad() *Config {
	cfg, err := load(".env")
	if err != nil {
		panic(err)
	}

	return cfg
}

func load(path string) (*Config, error) {
	if err := godotenv.Load(path); err != nil && !errors.Is(err, os.ErrNotExist) {
		return nil, err
	}

	var cfg Config
	if err := cleanenv.ReadEnv(&cfg); err != nil {
		return nil, err
	}

	return &cfg, nil
}
