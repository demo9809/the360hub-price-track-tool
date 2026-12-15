<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Reads and writes business settings. Defaults live in config/priceintel.php.
 * Secret values are encrypted at rest and are never returned to pages.
 */
class Settings
{
    /** @var array<string,mixed>|null */
    private ?array $cache = null;

    private function load(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $this->cache = [];
        if (! Schema::hasTable('settings')) {
            return $this->cache;
        }
        foreach (Setting::all() as $row) {
            $value = $row->value;
            if ($row->is_secret && $value !== null && $value !== '') {
                try {
                    $value = Crypt::decryptString($value);
                } catch (\Throwable) {
                    $value = '';
                }
            }
            $this->cache[$row->key] = $value;
        }

        return $this->cache;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $defaults = config('priceintel.defaults');
        $fallback = $defaults[$key] ?? $default;
        $stored = $this->load();
        if (! array_key_exists($key, $stored) || $stored[$key] === null) {
            return $fallback;
        }
        $value = $stored[$key];
        if (is_bool($fallback)) {
            return in_array($value, ['1', 1, true, 'true', 'on'], true);
        }
        if (is_int($fallback)) {
            return (int) $value;
        }

        return $value;
    }

    public function string(string $key): string
    {
        return (string) $this->get($key, '');
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key, false);
    }

    public function set(string $key, mixed $value): void
    {
        $secret = in_array($key, config('priceintel.secret_keys'), true);
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        $value = $value === null ? '' : (string) $value;
        $stored = ($secret && $value !== '') ? Crypt::encryptString($value) : $value;
        Setting::updateOrCreate(['key' => $key], ['value' => $stored, 'is_secret' => $secret]);
        $this->cache = null;
    }

    public function isSet(string $key): bool
    {
        return $this->string($key) !== '';
    }

    public function forget(): void
    {
        $this->cache = null;
    }
}
