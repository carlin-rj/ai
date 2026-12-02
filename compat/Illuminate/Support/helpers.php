<?php

namespace Illuminate\Support;

use Carbon\CarbonInterval;

if (! function_exists('Illuminate\\Support\\seconds')) {
    function seconds(int $seconds = 1): CarbonInterval
    {
        return CarbonInterval::seconds($seconds);
    }
}

if (! function_exists('Illuminate\\Support\\minutes')) {
    function minutes(int $minutes = 1): CarbonInterval
    {
        return CarbonInterval::minutes($minutes);
    }
}

if (! function_exists('Illuminate\\Support\\hours')) {
    function hours(int $hours = 1): CarbonInterval
    {
        return CarbonInterval::hours($hours);
    }
}

if (! function_exists('Illuminate\\Support\\days')) {
    function days(int $days = 1): CarbonInterval
    {
        return CarbonInterval::days($days);
    }
}

if (! function_exists('Illuminate\\Support\\weeks')) {
    function weeks(int $weeks = 1): CarbonInterval
    {
        return CarbonInterval::weeks($weeks);
    }
}

if (! function_exists('Illuminate\\Support\\months')) {
    function months(int $months = 1): CarbonInterval
    {
        return CarbonInterval::months($months);
    }
}

if (! function_exists('Illuminate\\Support\\years')) {
    function years(int $years = 1): CarbonInterval
    {
        return CarbonInterval::years($years);
    }
}
