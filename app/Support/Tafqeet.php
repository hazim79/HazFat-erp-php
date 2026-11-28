<?php

namespace App\Support;

use App\Models\Company\Currency;

/**
 * التفقيط: كتابة المبلغ بالحروف كما في الإيصالات، مثل
 * "فقط مئة وخمسة وعشرون ألف دينار لا غير".
 * يستخدم أسماء العملة وجزئها من بطاقة العملة (المفرد والجمع).
 */
final class Tafqeet
{
    private const ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'];

    private const TEENS = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const HUNDREDS = ['', 'مئة', 'مئتان', 'ثلاثمئة', 'أربعمئة', 'خمسمئة', 'ستمئة', 'سبعمئة', 'ثمانمئة', 'تسعمئة'];

    /** [مفرد، مثنى، جمع] لكل مرتبة. */
    private const SCALES = [
        1 => ['ألف', 'ألفان', 'آلاف'],
        2 => ['مليون', 'مليونان', 'ملايين'],
        3 => ['مليار', 'ملياران', 'مليارات'],
    ];

    public static function words(float|int|string $amount, ?Currency $currency = null): string
    {
        $amount = round(abs((float) $amount), 2);
        $whole = (int) floor($amount);
        $part = (int) round(($amount - $whole) * 100);

        $text = self::number($whole) ?: 'صفر';
        if ($currency) {
            $text .= ' '.self::noun($whole, $currency->name, $currency->name_plural ?: $currency->name);
        }
        if ($part > 0) {
            $text .= ' و'.self::number($part);
            if ($currency?->part_name) {
                $text .= ' '.self::noun($part, $currency->part_name, $currency->part_plural ?: $currency->part_name);
            }
        }

        return 'فقط '.$text.' لا غير';
    }

    /** العدد بالحروف (حتى 999 مليار). */
    public static function number(int $n): string
    {
        if ($n === 0) {
            return '';
        }

        $groups = [];
        $scale = 0;
        while ($n > 0) {
            $chunk = $n % 1000;
            if ($chunk > 0) {
                $groups[] = self::scaled($chunk, $scale);
            }
            $n = intdiv($n, 1000);
            $scale++;
        }

        return implode(' و', array_reverse($groups));
    }

    private static function scaled(int $chunk, int $scale): string
    {
        if ($scale === 0) {
            return self::belowThousand($chunk);
        }
        [$one, $two, $many] = self::SCALES[$scale] ?? self::SCALES[3];

        return match (true) {
            $chunk === 1 => $one,
            $chunk === 2 => $two,
            $chunk <= 10 => self::belowThousand($chunk).' '.$many,
            default => self::belowThousand($chunk).' '.$one,
        };
    }

    private static function belowThousand(int $n): string
    {
        $parts = [];
        if ($n >= 100) {
            $parts[] = self::HUNDREDS[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n >= 20) {
            $ones = $n % 10;
            $parts[] = $ones ? self::ONES[$ones].' و'.self::TENS[intdiv($n, 10)] : self::TENS[intdiv($n, 10)];
        } elseif ($n >= 10) {
            $parts[] = self::TEENS[$n - 10];
        } elseif ($n > 0) {
            $parts[] = self::ONES[$n];
        }

        return implode(' و', $parts);
    }

    /** تمييز العدد: من 3 إلى 10 بالجمع، وغير ذلك بالمفرد. */
    private static function noun(int $n, string $singular, string $plural): string
    {
        $lastTwo = $n % 100;

        return $lastTwo >= 3 && $lastTwo <= 10 ? $plural : $singular;
    }
}
