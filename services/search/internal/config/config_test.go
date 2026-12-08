package config

import (
	"os"
	"path/filepath"
	"testing"
)

func writeEnvFile(t *testing.T, contents string) string {
	t.Helper()

	path := filepath.Join(t.TempDir(), ".env")
	if err := os.WriteFile(path, []byte(contents), 0o600); err != nil {
		t.Fatalf("write env file: %v", err)
	}

	return path
}

func unsetenv(t *testing.T, keys ...string) {
	t.Helper()

	for _, key := range keys {
		oldValue, wasSet := os.LookupEnv(key)
		if err := os.Unsetenv(key); err != nil {
			t.Fatalf("unset %s: %v", key, err)
		}

		t.Cleanup(func() {
			if wasSet {
				_ = os.Setenv(key, oldValue)
				return
			}
			_ = os.Unsetenv(key)
		})
	}
}

func TestLoadEnvironmentOverridesEnvFile(t *testing.T) {
	path := writeEnvFile(t, "MEILI_URL=http://file:7700\nMEILI_API_KEY=file-key\nAPP_PORT=1111\n")

	t.Setenv("MEILI_URL", "http://env:7700")
	t.Setenv("MEILI_API_KEY", "env-key")
	t.Setenv("APP_PORT", "2222")

	cfg, err := load(path)
	if err != nil {
		t.Fatalf("load() error: %v", err)
	}

	if cfg.Meili.MeiliURL != "http://env:7700" {
		t.Fatalf("MeiliURL = %q, want %q", cfg.Meili.MeiliURL, "http://env:7700")
	}
	if cfg.Meili.APIKey != "env-key" {
		t.Fatalf("APIKey = %q, want %q", cfg.Meili.APIKey, "env-key")
	}
	if cfg.App.Port != "2222" {
		t.Fatalf("Port = %q, want %q", cfg.App.Port, "2222")
	}
}

func TestLoadUsesEnvFileWhenEnvironmentIsEmpty(t *testing.T) {
	unsetenv(t, "MEILI_URL", "MEILI_API_KEY")

	path := writeEnvFile(t, "MEILI_URL=http://file:7700\nMEILI_API_KEY=file-key\n")

	cfg, err := load(path)
	if err != nil {
		t.Fatalf("load() error: %v", err)
	}

	if cfg.Meili.MeiliURL != "http://file:7700" {
		t.Fatalf("MeiliURL = %q, want %q", cfg.Meili.MeiliURL, "http://file:7700")
	}
	if cfg.Meili.APIKey != "file-key" {
		t.Fatalf("APIKey = %q, want %q", cfg.Meili.APIKey, "file-key")
	}
}

func TestLoadRequiresMeiliSettings(t *testing.T) {
	unsetenv(t, "MEILI_URL", "MEILI_API_KEY")

	if _, err := load(filepath.Join(t.TempDir(), "missing.env")); err == nil {
		t.Fatal("load() = nil, want error for missing required settings")
	}
}
