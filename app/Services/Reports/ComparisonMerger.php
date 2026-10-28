<?php

namespace App\Services\Reports;

use Illuminate\Support\Collection;

final class ComparisonMerger
{
    public static function merge(Collection $current, Collection $compared, string $key, string $value = 'total'): Collection
    {
        $cur = $current->keyBy($key);
        $cmp = $compared->keyBy($key);

        return $cur->keys()->merge($cmp->keys())->unique()->map(function ($k) use ($cur, $cmp, $key, $value) {
            $a = (int) ($cur[$k][$value] ?? 0);
            $b = (int) ($cmp[$k][$value] ?? 0);

            return [
                $key => $k,
                'current' => $a,
                'compared' => $b,
                'change' => $a - $b,
                'change_pct' => $b === 0 ? ($a === 0 ? '0.0%' : 'New') : sprintf('%+.1f%%', ($a - $b) / $b * 100),
            ];
        })->sortByDesc('current')->values();
    }
}
