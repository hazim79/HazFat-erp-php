<?php

namespace App\Support\Bak;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * جداول التدقيق `X_bak` (تحاكي جداول xxxBak في النظام المرجعي).
 *
 * لكل جدول X جدول X_bak بكل أعمدته (بلا مفاتيح أو قيود فريدة)
 * إضافة إلى أعمدة النظام المرجعي الأربعة:
 *   bak_date (UpdateDate) · bak_user_id (UpdateUser) · bak_kind (UpdateKind) · bak_version (UpdateCount)
 */
class BakTable
{
    public const KIND_UPDATE = 1;

    public const KIND_DELETE = 2;

    /** ينشئ X_bak من بنية X الحالية، أو يضيف إليه الأعمدة الناقصة إن كان موجوداً. */
    public static function sync(string $table, ?string $connection = null): void
    {
        self::assertName($table);
        $db = DB::connection($connection);
        $bak = $table.'_bak';
        $columns = self::columns($db, $table);

        if ($columns === []) {
            throw new InvalidArgumentException("الجدول {$table} غير موجود.");
        }

        $existing = array_column(self::columns($db, $bak), 'name');

        if ($existing === []) {
            $defs = [
                '`bak_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                '`bak_date` DATETIME NOT NULL',
                '`bak_user_id` BIGINT UNSIGNED NULL',
                '`bak_kind` TINYINT UNSIGNED NOT NULL',
                '`bak_version` INT UNSIGNED NOT NULL',
            ];
            foreach ($columns as $c) {
                $defs[] = "`{$c['name']}` {$c['type']} NULL";
            }
            $key = $columns[0]['name'];
            $defs[] = "KEY `{$bak}_record` (`{$key}`, `bak_version`)";
            $db->statement("CREATE TABLE `{$bak}` (".implode(', ', $defs).') DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

            return;
        }

        foreach ($columns as $c) {
            if (! in_array($c['name'], $existing, true)) {
                $db->statement("ALTER TABLE `{$bak}` ADD COLUMN `{$c['name']}` {$c['type']} NULL");
            }
        }
    }

    public static function drop(string $table, ?string $connection = null): void
    {
        self::assertName($table);
        DB::connection($connection)->statement("DROP TABLE IF EXISTS `{$table}_bak`");
    }

    /** @return list<array{name:string,type:string}> */
    private static function columns(Connection $db, string $table): array
    {
        $rows = $db->select(
            'SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        );

        return array_map(fn ($r) => ['name' => $r->name, 'type' => $r->type], $rows);
    }

    private static function assertName(string $table): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,59}$/', $table)) {
            throw new InvalidArgumentException("اسم جدول غير صالح: {$table}");
        }
    }
}
