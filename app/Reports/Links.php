<?php

namespace App\Reports;

/** روابط الانتقال من التقارير إلى المستندات والبطاقات والتقارير الأخرى. */
final class Links
{
    private const ENTRY_ROUTES = [
        1 => 'entries.simple', 2 => 'entries.compound', 3 => 'entries.cash_day', 4 => 'entries.compound_day',
        5 => 'entries.receipt', 6 => 'entries.payment', 7 => 'entries.order_receipt', 8 => 'entries.order_payment',
        9 => 'entries.order_spend', 10 => 'entries.opening',
    ];

    /** رابط مصدر القيد: السند نفسه، أو سند الدين، أو الفاتورة. */
    public static function journal(int $kind, int $journalId, ?int $sourceId = null, ?int $invoiceTypeId = null): ?string
    {
        if (isset(self::ENTRY_ROUTES[$kind])) {
            return route(self::ENTRY_ROUTES[$kind], ['id' => $journalId]);
        }
        if ($kind === 11 && $sourceId) {
            return route('entries.papers', ['id' => $sourceId]);
        }
        if ($kind === 12) {
            return route('entries.papers_settle');
        }
        if ($kind === 16) {
            return route('settings.profit_distribution', ['id' => $journalId]);
        }
        if ($kind >= 20 && $sourceId && $invoiceTypeId) {
            return self::invoice($invoiceTypeId, $sourceId);
        }

        return null;
    }

    public static function invoice(int $typeId, int $id): string
    {
        return route('invoices.screen', ['type' => $typeId, 'id' => $id]);
    }

    public static function report(string $key, array $filters): string
    {
        return route('reports.show', ['key' => $key] + $filters);
    }
}
