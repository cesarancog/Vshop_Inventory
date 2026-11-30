<?php

namespace App\Services;

use App\Models\Setting;

class StoreSettings
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->cache === null) {
            $defaults = config('vshop.settings');
            $stored = Setting::query()->pluck('value', 'key')->all();
            $this->cache = [];

            foreach ($defaults as $key => $default) {
                $this->cache[$key] = array_key_exists($key, $stored) ? $this->cast($stored[$key], $default) : $default;
            }
        }

        return $this->cache;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /** @param array<string, mixed> $values */
    public function update(array $values): void
    {
        foreach (array_intersect_key($values, config('vshop.settings')) as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value],
            );
        }

        $this->cache = null;
    }

    private function cast(?string $value, mixed $default): mixed
    {
        return match (true) {
            is_bool($default) => $value === '1',
            is_int($default) => (int) $value,
            is_float($default) => (float) $value,
            default => (string) $value,
        };
    }
}
