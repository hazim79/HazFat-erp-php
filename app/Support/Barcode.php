<?php

namespace App\Support;

/**
 * رسم الباركود SVG للطباعة على اللصاقات: EAN-13 للباركود التجاري ذي 13 رقماً صحيحاً، و Code128-B لغيره.
 */
final class Barcode
{
    /** أنماط Code128 (عرض الخطوط والفراغات بالتناوب)، الفهرس = قيمة الرمز. */
    private const C128 = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

    private const EAN_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

    /** سلسلة الوحدات (1 خط، 0 فراغ) للرمز. */
    public static function modules(string $code): string
    {
        return self::isEan13($code) ? self::ean13($code) : self::code128($code);
    }

    public static function isEan13(string $code): bool
    {
        if (! preg_match('/^\d{13}$/', $code)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $code[$i] * ($i % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) $code[12];
    }

    public static function code128(string $code): string
    {
        $code = preg_replace('/[^\x20-\x7E]/', '', $code);
        $values = [104];
        foreach (str_split($code) as $ch) {
            $values[] = ord($ch) - 32;
        }
        $check = $values[0];
        foreach (array_slice($values, 1) as $i => $v) {
            $check += ($i + 1) * $v;
        }
        $values[] = $check % 103;
        $values[] = 106;

        $out = '';
        foreach ($values as $v) {
            foreach (str_split(self::C128[$v]) as $i => $w) {
                $out .= str_repeat($i % 2 ? '0' : '1', (int) $w);
            }
        }

        return $out;
    }

    public static function ean13(string $code): string
    {
        $parity = self::EAN_PARITY[(int) $code[0]];
        $out = '101';
        for ($i = 1; $i <= 6; $i++) {
            $l = self::EAN_L[(int) $code[$i]];
            $out .= $parity[$i - 1] === 'L' ? $l : strrev(strtr($l, '01', '10'));
        }
        $out .= '01010';
        for ($i = 7; $i <= 12; $i++) {
            $out .= strtr(self::EAN_L[(int) $code[$i]], '01', '10');
        }

        return $out.'101';
    }

    /** SVG بعرض وارتفاع بالمليمتر، مع منطقة هادئة على الجانبين. */
    public static function svg(string $code, float $widthMm, float $heightMm): string
    {
        $modules = self::modules($code);
        $quiet = 10;
        $total = strlen($modules) + 2 * $quiet;
        $rects = '';
        $x = $quiet;
        foreach (preg_split('/(?<=(.))(?!\1)/', $modules, -1, PREG_SPLIT_NO_EMPTY) as $run) {
            if ($run[0] === '1') {
                $rects .= '<rect x="'.$x.'" y="0" width="'.strlen($run).'" height="100"/>';
            }
            $x += strlen($run);
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="باركود '.e($code).'" viewBox="0 0 '.$total.' 100" preserveAspectRatio="none" '
            .'style="width:'.$widthMm.'mm;height:'.$heightMm.'mm;display:block" shape-rendering="crispEdges" fill="#000">'.$rects.'</svg>';
    }
}
