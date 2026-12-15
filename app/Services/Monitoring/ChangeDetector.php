<?php

namespace App\Services\Monitoring;

use App\Models\PriceHistory;

class ChangeDetector
{
    /** @return string first|increase|decrease|promo_started|promo_ended|unavailable|back_in_stock|unchanged */
    public function detect(?PriceHistory $previous, ExtractionResult $new): string
    {
        if (! $previous) {
            return 'first';
        }
        if ($previous->availability === 'in_stock' && $new->availability === 'out_of_stock') {
            return 'unavailable';
        }
        if ($previous->availability === 'out_of_stock' && $new->availability === 'in_stock') {
            return 'back_in_stock';
        }
        $prevHadSale = $previous->sale_price !== null;
        $newHasSale = $new->sale !== null;
        if (! $prevHadSale && $newHasSale) {
            return 'promo_started';
        }
        if ($prevHadSale && ! $newHasSale) {
            return 'promo_ended';
        }
        $cmp = $new->effective->compareTo((string) $previous->effective_price);

        return $cmp > 0 ? 'increase' : ($cmp < 0 ? 'decrease' : 'unchanged');
    }
}
