<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** الشركة (القاعدة المركزية). لكل شركة سنوات، ولكل سنة قاعدة بيانات. */
class Company extends Model
{
    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['id', 'name', 'notes'];

    public function years(): HasMany
    {
        return $this->hasMany(CompanyYear::class)->orderByDesc('fiscal_year');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public static function nextId(): int
    {
        return ((int) static::max('id')) + 1;
    }
}
