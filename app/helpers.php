<?php

use App\Support\Labels;

if (! function_exists('lbl')) {
    /** اسم الحقل أو المصطلح، مع تسمية المستخدم إن وُجدت. */
    function lbl(string $key): string
    {
        return Labels::get($key);
    }
}
