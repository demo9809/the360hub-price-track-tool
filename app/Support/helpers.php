<?php

use Illuminate\Support\Carbon;

if (! function_exists('dt')) {
    /** Format a UTC timestamp in the display timezone (Asia/Dubai). */
    function dt($ts, string $fmt = 'd M Y, H:i'): string
    {
        if (! $ts) {
            return '-';
        }

        return Carbon::parse($ts)->timezone(config('priceintel.display_timezone'))->format($fmt);
    }
}

if (! function_exists('ago')) {
    function ago($ts): string
    {
        return $ts ? Carbon::parse($ts)->diffForHumans(short: true, parts: 1) : 'never';
    }
}

if (! function_exists('aed')) {
    function aed($v): string
    {
        return ($v === null || $v === '') ? '-' : 'AED '.\App\Support\Money::fmt($v);
    }
}
