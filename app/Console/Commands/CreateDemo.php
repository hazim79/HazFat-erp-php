<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Demo\DemoCompany;
use Illuminate\Console\Command;

/** ينشئ الشركة التجريبية ببيانات سنة كاملة للتجربة والتدريب. */
class CreateDemo extends Command
{
    protected $signature = 'hazfat:demo {--company=50 : رقم الشركة التجريبية} {--year= : السنة المالية (الحالية افتراضياً)} {--replace : استبدال الشركة التجريبية إن وُجدت}';

    protected $description = 'إنشاء شركة تجريبية ببيانات كاملة (حسابات، مواد، فواتير، قيود، كاشير، مطعم)';

    public function handle(DemoCompany $demo): int
    {
        $admin = User::where('is_system_admin', true)->orderBy('id')->first();
        if (! $admin) {
            $this->error('أنشئ مدير النظام أولاً من شاشة الإعداد الأولى في المتصفح.');

            return self::FAILURE;
        }
        $r = $demo->create((int) $this->option('company'), $admin->id, $this->option('year') ? (int) $this->option('year') : null, (bool) $this->option('replace'));
        $this->info('أُنشئت '.DemoCompany::NAME.' في القاعدة '.$r['year']->db_name.':');
        foreach ($r['counts'] as $label => $n) {
            $this->line("  {$label}: {$n}");
        }

        return self::SUCCESS;
    }
}
