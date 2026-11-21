<?php

namespace App\Models;

use App\Support\CompanyDatabase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سنة مالية لشركة، ولها قاعدة مستقلة HazFatErp_NN_YYYY. */
class CompanyYear extends Model
{
    protected $fillable = [
        'company_id', 'fiscal_year', 'start_date', 'end_date', 'db_name',
        'is_active', 'is_closed', 'external_backup_path',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
            'is_closed' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompanyYear $year) {
            $year->db_name ??= CompanyDatabase::nameFor($year->company_id, $year->fiscal_year);
            $year->start_date ??= "{$year->fiscal_year}-01-01";
            $year->end_date ??= "{$year->fiscal_year}-12-31";
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function label(): string
    {
        return $this->company->name.' '.$this->fiscal_year;
    }
}
