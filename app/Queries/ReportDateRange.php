<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

class ReportDateRange
{
    public static function apply(EloquentBuilder|Builder $query, string $column, ?string $from, ?string $to, bool $dateOnly = false): void
    {
        if ($from) {
            $date = CarbonImmutable::parse($from)->startOfDay();
            $query->where($column, '>=', $dateOnly ? $date->toDateString() : $date->format('Y-m-d H:i:s'));
        }
        if ($to) {
            $date = CarbonImmutable::parse($to)->startOfDay()->addDay();
            $query->where($column, '<', $dateOnly ? $date->toDateString() : $date->format('Y-m-d H:i:s'));
        }
    }
}
