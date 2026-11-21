<?php

namespace App\Support\Bak;

use Illuminate\Support\Facades\Auth;

/**
 * يحفظ النسخة السابقة من السجل في جدول X_bak قبل كل تعديل أو حذف،
 * داخل نفس اتصال قاعدة البيانات (فيدخل في نفس المعاملة).
 *
 * ملاحظة: يعمل عبر أحداث النماذج، فالتعديل والحذف يجب أن يمرّا بالنموذج
 * لا بأوامر جماعية مثل Account::where(...)->update().
 */
trait HasBak
{
    public static function bootHasBak(): void
    {
        static::updating(function ($model) {
            if ($model->isDirty()) {
                $model->writeBak(BakTable::KIND_UPDATE);
            }
        });

        static::deleting(fn ($model) => $model->writeBak(BakTable::KIND_DELETE));
    }

    public function writeBak(int $kind): void
    {
        $bak = $this->getTable().'_bak';
        $query = $this->getConnection()->table($bak);

        $version = (int) $query->clone()
            ->where($this->getKeyName(), $this->getKey())
            ->max('bak_version') + 1;

        $query->insert($this->getRawOriginal() + [
            'bak_date' => now(),
            'bak_user_id' => Auth::id(),
            'bak_kind' => $kind,
            'bak_version' => $version,
        ]);
    }
}
