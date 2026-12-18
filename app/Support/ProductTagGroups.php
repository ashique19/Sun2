<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

class ProductTagGroups
{
    public const SETTING_KEY = 'product_tag_groups';

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'material' => 'Material',
            'color' => 'Color',
            'size' => 'Size',
            'feature' => 'Feature',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $raw = Setting::getValue(self::SETTING_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return self::defaults();
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || $decoded === []) {
            return self::defaults();
        }

        $groups = [];
        foreach ($decoded as $key => $label) {
            $slug = Str::slug((string) $key, '_');
            $name = trim((string) $label);
            if ($slug !== '' && $name !== '') {
                $groups[$slug] = $name;
            }
        }

        return $groups !== [] ? $groups : self::defaults();
    }

    /**
     * @return array{key: string, label: string}
     */
    public static function add(string $label): array
    {
        $label = trim($label);
        $groups = self::all();
        $base = Str::slug($label, '_') ?: 'group';
        $key = $base;
        $i = 2;
        while (isset($groups[$key])) {
            $key = $base.'_'.$i++;
        }

        $groups[$key] = $label;
        self::save($groups);

        return ['key' => $key, 'label' => $label];
    }

    public static function rename(string $key, string $newLabel): void
    {
        $newLabel = trim($newLabel);
        if ($newLabel === '') {
            return;
        }

        $groups = self::all();
        if (! isset($groups[$key])) {
            return;
        }

        $groups[$key] = $newLabel;
        self::save($groups);
    }

    public static function remove(string $key): void
    {
        $groups = self::all();
        if (count($groups) <= 1 || ! isset($groups[$key])) {
            return;
        }

        unset($groups[$key]);
        self::save($groups);
    }

    /**
     * @param  array<string, string>  $groups
     */
    public static function save(array $groups): void
    {
        Setting::putValue(
            self::SETTING_KEY,
            json_encode($groups, JSON_UNESCAPED_UNICODE),
            'catalog',
        );
    }
}
