<?php

namespace App\Http\Controllers;

use App\Models\Competitor;
use App\Models\Product;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class ExportController extends Controller
{
    public function comparison(string $format)
    {
        $competitors = Competitor::where('is_enabled', true)->orderBy('name')->get();
        $products = Product::where('is_tracked', true)->with(['links', 'currentCost', 'recommendation'])->orderBy('name')->get();
        $canSeeCosts = auth()->user()->canManage();

        $head = array_merge(['Product', 'SKU', 'Category', 'Our price (AED)'], $canSeeCosts ? ['Supplier cost (AED)', 'Minimum profitable price'] : [], array_map(fn ($c) => $c->name.' (AED)', $competitors->all()),
            ['Market lowest', 'Market median', 'Suggested price', 'Status', 'Explanation']);
        $rows = [$head];
        foreach ($products as $p) {
            $rec = $p->recommendation;
            $row = [$p->name, $p->sku, $p->category, $p->wooPrice()];
            if ($canSeeCosts) {
                $row[] = $p->currentCost?->total();
                $row[] = $rec?->minimum_price;
            }
            foreach ($competitors as $c) {
                $l = $p->links->where('competitor_id', $c->id)->where('is_enabled', true)->first();
                $row[] = $l && $l->last_effective_price !== null ? (string) $l->last_effective_price.($l->last_availability === 'out_of_stock' ? ' (out of stock)' : '') : '';
            }
            array_push($row, $rec?->market_lowest, $rec?->market_median, $rec?->recommended_price, $rec?->status, $rec?->explanation);
            $rows[] = $row;
        }

        $name = 'price-comparison-'.now()->format('Ymd-Hi').'.'.$format;
        $tmp = tempnam(sys_get_temp_dir(), 'exp');
        $w = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $w->openToFile($tmp);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues(array_map(fn ($v) => $v === null ? '' : (is_numeric($v) && ! str_starts_with((string) $v, '0') ? (float) $v : (string) $v), $r)));
        }
        $w->close();

        return response()->download($tmp, $name)->deleteFileAfterSend(true);
    }
}
