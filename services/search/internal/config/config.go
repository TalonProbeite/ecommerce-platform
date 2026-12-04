package config

import (
	"time"

	"github.com/ilyakaznacheev/cleanenv"
)

type RedisConfig struct {
	RedisURL string `env:"REDIS_URL" env-required:"true"`
}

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
	Redis  RedisConfig
	App    AppConfig
}

func MustLoad() *Config {
	var cfg Config

	if err := cleanenv.ReadConfig(".env", &cfg); err != nil {
		if envErr := cleanenv.ReadEnv(&cfg); envErr != nil {
			panic(envErr)
		}
	}

	return &cfg
}
