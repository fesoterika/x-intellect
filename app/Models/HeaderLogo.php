<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'path'])]
class HeaderLogo extends Model
{
    public const DEFAULT_KEY = 'standard';

    private const SETTING_KEY = 'header_logo';

    private const BUILT_IN = [
        self::DEFAULT_KEY => ['name' => 'Обычный', 'src' => '/favicon.svg'],
        'new-year' => [
            'name' => 'Новогодний',
            'src' => '/favicon.svg',
            'overlay' => '/images/header-logo-new-year.png',
        ],
    ];

    public static function activeKey(): string
    {
        // The small settings lookup keeps concurrent selections in sync with the database.
        return Setting::query()->whereKey(self::SETTING_KEY)->value('value') ?? self::DEFAULT_KEY;
    }

    public static function setActiveKey(string $key): void
    {
        Setting::query()->upsert([['key' => self::SETTING_KEY, 'value' => $key]], ['key'], ['value']);
    }

    public static function choices(): array
    {
        $logos = self::BUILT_IN;
        $disk = Storage::disk('public');

        foreach (static::query()->orderBy('name')->orderBy('id')->get() as $logo) {
            if ($disk->exists($logo->path)) {
                $logos['upload-'.$logo->id] = $logo->preview();
            }
        }

        return $logos;
    }

    public static function current(): array
    {
        $key = self::activeKey();
        if (isset(self::BUILT_IN[$key])) {
            return self::BUILT_IN[$key];
        }

        if (preg_match('/\Aupload-([1-9][0-9]*)\z/', $key, $matches)) {
            $logo = static::find($matches[1]);
            if ($logo && Storage::disk('public')->exists($logo->path)) {
                return $logo->preview();
            }
        }

        return self::BUILT_IN[self::DEFAULT_KEY];
    }

    private function preview(): array
    {
        return ['name' => $this->name, 'src' => '/storage/'.$this->path];
    }
}
