<?php

namespace App\Services\Results;

use Carbon\Carbon;

class ExportLabels
{
    public const REASONS = [
        'slow_connection'    => 'اتصال بطيء',
        'did_not_understand' => 'لم أفهم المهمة',
        'unclear_interface'  => 'الواجهة غير واضحة',
        'other'              => 'سبب آخر',
    ];

    public const STATUSES = [
        'open'        => 'مفتوح',
        'in_progress' => 'قيد المعالجة',
        'fixed'       => 'تم الحل',
    ];

    public static function reason(?string $value): string
    {
        return $value === null || $value === '' ? '' : (self::REASONS[$value] ?? $value);
    }

    public static function status(?string $value): string
    {
        return $value === null || $value === '' ? '' : (self::STATUSES[$value] ?? $value);
    }

    
    public static function tester(mixed $number): string
    {
        return $number === null || $number === '' ? '' : 'مختبر #'.$number;
    }

    
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }

        return intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

   
    public static function date(?string $iso): string
    {
        if (! $iso) {
            return '';
        }

        return Carbon::parse($iso)
            ->timezone(config('results.export_timezone', 'Asia/Aden'))
            ->format('Y-m-d H:i');
    }
}