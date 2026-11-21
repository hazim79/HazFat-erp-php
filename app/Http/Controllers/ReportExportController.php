<?php

namespace App\Http\Controllers;

use App\Reports\Registry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** تصدير التقرير إلى Excel (CSV بترميز UTF-8 يفتحه Excel بالعربية مباشرة). */
class ReportExportController
{
    public function __invoke(Request $request, string $key): StreamedResponse
    {
        $report = Registry::make($key);
        abort_unless($request->user()->hasPermission($report->permission()), 403);

        $filters = [];
        foreach ($report->filters() as $name => $def) {
            $filters[$name] = $request->query($name, $def['default'] ?? ($def['type'] === 'check' ? false : ''));
        }
        $result = $report->run($filters);

        return response()->streamDownload(function () use ($report, $result) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$report->title()]);
            foreach ($result['summary'] as [$label, $value]) {
                fputcsv($out, [$label, \App\Support\Format::strip((string) $value)]);
            }
            foreach ($result['tables'] as $table) {
                fputcsv($out, []);
                if ($table['title']) {
                    fputcsv($out, [$table['title']]);
                }
                fputcsv($out, array_column($table['columns'], 0));
                foreach ($table['rows'] as $row) {
                    fputcsv($out, array_map(fn ($k) => self::plain($row[$k] ?? ''), array_keys($table['columns'])));
                }
                if ($table['totals']) {
                    fputcsv($out, array_map(fn ($k) => self::plain($table['totals'][$k] ?? ''), array_keys($table['columns'])));
                }
            }
            fclose($out);
        }, $key.'-'.date('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function plain(mixed $v): string
    {
        return is_float($v) ? rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.') : \App\Support\Format::strip((string) $v);
    }
}
