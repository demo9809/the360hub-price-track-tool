<?php

namespace App\Services\Import;

use App\Models\Competitor;
use App\Models\CompetitorLink;
use App\Models\Product;
use App\Services\Woo\ProductTracker;
use App\Services\Woo\WooClient;
use App\Services\Woo\WooException;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads the competitor links spreadsheet. Nothing is created until the person
 * has seen the preview and pressed Import. "Not found" means no link, never a guess.
 */
class ImportService
{
    public function __construct(private WooClient $woo, private ProductTracker $tracker) {}

    /** @return array{rows:array,notes:array} */
    public function parse(string $path, string $extension): array
    {
        $reader = strtolower($extension) === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($c) => is_string($c) ? trim($c) : (is_scalar($c) ? (string) $c : ''), $row->toArray());
            }
            break; // first sheet only
        }
        $reader->close();
        if (count($rows) < 2) {
            return ['rows' => [], 'notes' => ['The file has no data rows.']];
        }

        $header = array_shift($rows);
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $col = ['name' => null, 'category' => null, 'thehub' => null];
        $compCols = [];
        $notes = [];
        $competitors = Competitor::all();
        foreach ($header as $i => $h) {
            $n = $norm($h);
            if ($n === '' || $n === '#') {
                continue;
            }
            if (str_contains($n, 'productname') || $n === 'name' || $n === 'product') {
                $col['name'] = $i;
            } elseif ($n === 'category') {
                $col['category'] = $i;
            } elseif (str_contains($n, 'the360hub') || str_contains($n, 'productlink')) {
                $col['thehub'] = $i;
            } else {
                $match = $competitors->first(function ($c) use ($norm, $n) {
                    $cn = $norm($c->name);

                    return $cn === $n || (strlen($n) >= 3 && (str_contains($cn, $n) || str_contains($n, $cn)));
                });
                if ($match) {
                    $compCols[$i] = $match;
                } else {
                    $notes[] = 'Column "'.$h.'" was ignored because no competitor with that name is set up. This is expected for a website you have chosen not to monitor.';
                }
            }
        }
        if ($col['name'] === null || $col['thehub'] === null) {
            return ['rows' => [], 'notes' => ['The file needs "Product Name" and "Product Link (the360hub)" columns.']];
        }

        $seen = [];
        $out = [];
        foreach ($rows as $idx => $r) {
            $name = $r[$col['name']] ?? '';
            if ($name === '' && ($r[$col['thehub']] ?? '') === '') {
                continue;
            }
            $links = [];
            $warnings = [];
            foreach ($compCols as $i => $comp) {
                $v = trim($r[$i] ?? '');
                if ($v === '' || strcasecmp($v, 'not found') === 0 || $v === '-') {
                    $links[$comp->id] = null;

                    continue;
                }
                $links[$comp->id] = $v;
            }
            $row = [
                'row' => $idx + 2, 'category' => $col['category'] !== null ? ($r[$col['category']] ?? '') : '', 'name' => $name,
                'thehub_url' => $r[$col['thehub']] ?? '', 'links' => $links, 'include' => true,
            ];
            $out[] = $row;
        }

        return ['rows' => $this->validateRows($out, $competitors), 'notes' => $notes];
    }

    /** Adds warnings and errors to each row. Safe to run again after the person edits. */
    public function validateRows(array $rows, $competitors = null): array
    {
        $competitors ??= Competitor::all();
        $seen = [];
        foreach ($rows as &$row) {
            $row['warnings'] = [];
            $row['errors'] = [];
            $row['link_status'] = [];
            if (trim($row['thehub_url']) === '' || ! $this->validUrl($row['thehub_url'])) {
                $row['warnings'][] = 'No valid The360Hub product link. The product will be added by name only, without a WooCommerce connection.';
            }
            foreach ($row['links'] as $cid => $url) {
                $comp = $competitors->firstWhere('id', (int) $cid);
                if ($url === null || $url === '') {
                    $row['link_status'][$cid] = 'none';

                    continue;
                }
                if (! $this->validUrl($url)) {
                    $row['link_status'][$cid] = 'invalid';
                    $row['errors'][] = "{$comp->name}: not a valid web address.";

                    continue;
                }
                $host = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
                if ($host !== preg_replace('/^www\./', '', $comp->host())) {
                    $row['link_status'][$cid] = 'wrong_site';
                    $row['errors'][] = "{$comp->name}: the link points to {$host}, not {$comp->host()}.";

                    continue;
                }
                $canon = CompetitorLink::canonicalize($url);
                $key = $comp->id.'|'.$canon;
                if (isset($seen[$key])) {
                    $row['link_status'][$cid] = 'duplicate';
                    $row['errors'][] = "{$comp->name}: the same link is already used on row {$seen[$key]}.";

                    continue;
                }
                $seen[$key] = $row['row'];
                if (CompetitorLink::where('competitor_id', $comp->id)->where('canonical_url', $canon)->exists()) {
                    $row['link_status'][$cid] = 'exists';
                    $row['warnings'][] = "{$comp->name}: this link is already in the system and will be skipped.";

                    continue;
                }
                $row['link_status'][$cid] = 'ok';
            }
        }

        return $rows;
    }

    /** @return array{products:int,links:int,skipped:int,messages:array} */
    public function commit(array $rows): array
    {
        $competitors = Competitor::all();
        $rows = $this->validateRows($rows, $competitors);
        $res = ['products' => 0, 'links' => 0, 'skipped' => 0, 'messages' => []];
        foreach ($rows as $row) {
            if (empty($row['include'])) {
                $res['skipped']++;

                continue;
            }
            $product = $this->findOrCreate($row, $res);
            if (! $product) {
                $res['skipped']++;

                continue;
            }
            $res['products']++;
            foreach ($row['links'] as $cid => $url) {
                if (($row['link_status'][$cid] ?? '') !== 'ok') {
                    if (in_array($row['link_status'][$cid] ?? '', ['invalid', 'wrong_site', 'duplicate'], true)) {
                        $res['messages'][] = "Row {$row['row']}: a link was not imported (".$row['link_status'][$cid].').';
                    }

                    continue;
                }
                $comp = $competitors->firstWhere('id', (int) $cid);
                CompetitorLink::create([
                    'product_id' => $product->id, 'competitor_id' => $comp->id, 'url' => trim($url), 'canonical_url' => CompetitorLink::canonicalize($url),
                    'match_status' => 'needs_review', 'match_notes' => 'Imported from the spreadsheet. Waiting for the first check.', 'next_check_at' => now(),
                ]);
                $res['links']++;
            }
        }

        return $res;
    }

    private function findOrCreate(array $row, array &$res): ?Product
    {
        $slug = $this->slugFrom($row['thehub_url']);
        if ($slug && $this->woo->configured()) {
            try {
                $w = $this->woo->findBySlug($slug);
            } catch (WooException $e) {
                $res['messages'][] = "Row {$row['row']} ({$row['name']}): ".$e->getMessage();

                return null;
            }
            if ($w) {
                if ($w['type'] === 'variable') {
                    $vars = $this->woo->variations($w['id']);
                    if (count($vars) !== 1) {
                        $res['messages'][] = "Row {$row['row']} ({$row['name']}) is a variable product with ".count($vars).' variations. Add the right variation from Products > Add products, then link competitors on its page.';

                        return null;
                    }

                    return $this->tracker->track($vars[0], $w);
                }
                $p = $this->tracker->track($w);
                $p->update(['original_name' => $row['name'] ?: $p->name, 'category' => $row['category'] ?: $p->category]);

                return $p;
            }
            $res['messages'][] = "Row {$row['row']} ({$row['name']}): no WooCommerce product with the address ending '{$slug}'. It was added by name only.";
        } elseif ($slug) {
            $res['messages'][] = "Row {$row['row']} ({$row['name']}): WooCommerce is not connected, so it was added by name only. Connect WooCommerce and use Products > Add products to link it.";
        }

        return Product::create([
            'source' => 'manual', 'name' => $row['name'], 'original_name' => $row['name'], 'category' => $row['category'] ?: null,
            'slug' => $slug, 'permalink' => $row['thehub_url'] ?: null, 'is_tracked' => true,
        ]);
    }

    private function slugFrom(string $url): ?string
    {
        if (! $this->validUrl($url)) {
            return null;
        }
        $segs = array_values(array_filter(explode('/', (string) parse_url($url, PHP_URL_PATH))));

        return $segs ? end($segs) : null;
    }

    private function validUrl(string $u): bool
    {
        return (bool) filter_var($u, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($u, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
