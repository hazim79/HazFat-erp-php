<?php

namespace App\Support;

use App\Models\CompanyYear;
use Database\Seeders\Company\CompanyTemplateSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * قاعدة لكل شركة ولكل سنة مالية، كما في النظام المرجعي (Ref062026).
 * الاسم: HazFatErp_{رقم الشركة بخانتين}_{السنة} مثل HazFatErp_06_2026.
 */
class CompanyDatabase
{
    public const CONNECTION = 'company';

    public const MIGRATIONS = 'database/migrations/company';

    public static function nameFor(int $companyId, int $year): string
    {
        if ($companyId < 1 || $companyId > 99 || $year < 2000 || $year > 2999) {
            throw new InvalidArgumentException('رقم الشركة أو السنة خارج المدى المسموح.');
        }

        return sprintf('HazFatErp_%02d_%d', $companyId, $year);
    }

    public static function assertName(string $name): void
    {
        if (! preg_match('/^HazFatErp_\d{2}_\d{4}$/', $name)) {
            throw new InvalidArgumentException("اسم قاعدة غير صالح: {$name}");
        }
    }

    /** ينشئ قاعدة السنة، ويبني جداولها، ويحمّل القالب (دليل الحسابات والإعدادات الافتراضية). */
    public function create(CompanyYear $year, bool $seedTemplate = true): void
    {
        self::assertName($year->db_name);

        if ($this->exists($year->db_name)) {
            throw new RuntimeException("قاعدة البيانات {$year->db_name} موجودة مسبقاً.");
        }

        DB::statement("CREATE DATABASE `{$year->db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $this->connect($year->db_name);
        $this->migrate();

        if ($seedTemplate) {
            (new CompanyTemplateSeeder)->run($year);
        }
    }

    public function migrate(): void
    {
        Artisan::call('migrate', [
            '--database' => self::CONNECTION,
            '--path' => self::MIGRATIONS,
            '--force' => true,
        ]);
    }

    public function connect(string $database): void
    {
        self::assertName($database);
        Config::set('database.connections.'.self::CONNECTION.'.database', $database);
        DB::purge(self::CONNECTION);
    }

    public function exists(string $database): bool
    {
        self::assertName($database);

        return DB::selectOne('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$database]) !== null;
    }

    public function drop(string $database): void
    {
        self::assertName($database);
        DB::purge(self::CONNECTION);
        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }
}
