<?php

namespace App\Models\Company;

/** الإعدادات العامة (Configure): مفتاح => قيمة JSON. */
class Setting extends CompanyModel
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
