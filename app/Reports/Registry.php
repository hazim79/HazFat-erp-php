<?php

namespace App\Reports;

/** سجل التقارير: المفتاح في الرابط ⇐ صنف التقرير. */
final class Registry
{
    public const REPORTS = [
        // الحسابات
        'account_statement' => Accounts\AccountStatement::class,
        'receipts' => Accounts\Receipts::class,
        'daily' => Accounts\DailyJournal::class,
        'balances' => Accounts\Balances::class,
        'accounts_total' => Accounts\AccountsTotal::class,
        'papers' => Accounts\Papers::class,
        'accounts_tree' => Accounts\AccountsTree::class,
        'trial_balance' => Accounts\TrialBalance::class,
        'cash_flow' => Accounts\CashFlow::class,
        'depreciation' => Accounts\Depreciation::class,
        'cost_centers' => Accounts\CostCenters::class,
        'final_accounts' => Accounts\FinalAccounts::class,
        'visits' => Accounts\Visits::class,
        // المستودعات
        'invoices' => Stores\InvoicesList::class,
        'item_movement' => Stores\ItemMovement::class,
        'stock' => Stores\Stock::class,
        'stock_total' => Stores\StockTotal::class,
        'stock_serial' => Stores\StockSerial::class,
        'store_daily' => Stores\StoreDaily::class,
        'analysis' => Stores\SalesAnalysis::class,
        'statistics' => Stores\SalesStatistics::class,
        'due_invoices' => Stores\DueInvoices::class,
        'shipments' => Stores\Shipments::class,
        'items_tree' => Stores\ItemsTree::class,
        'manufacturing' => Stores\ManufacturingNeeds::class,
        // نقاط البيع
        'pos_cashiers' => Pos\Cashiers::class,
        'pos_payments' => Pos\Payments::class,
        'pos_shifts' => Pos\Shifts::class,
        'pos_loyalty' => Pos\Loyalty::class,
        // المطاعم
        'restaurant_sales' => Restaurant\Sales::class,
        'restaurant_items' => Restaurant\Items::class,
        'restaurant_delivery' => Restaurant\Delivery::class,
        'restaurant_voids' => Restaurant\Voids::class,
        'restaurant_times' => Restaurant\Times::class,
        // الملحقات
        'deleted_invoices' => Audit\DeletedInvoices::class,
        'deleted_entries' => Audit\DeletedEntries::class,
    ];

    public static function make(string $key): Report
    {
        abort_unless(isset(self::REPORTS[$key]), 404, 'تقرير غير معروف.');

        return new (self::REPORTS[$key]);
    }
}
