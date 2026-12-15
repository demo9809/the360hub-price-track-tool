<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competitor;
use App\Models\ImportBatch;
use App\Services\Import\ImportService;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function index()
    {
        return view('import.index', ['batches' => ImportBatch::latest('id')->limit(10)->get(), 'competitors' => Competitor::orderBy('name')->get()]);
    }

    public function upload(Request $r, ImportService $svc)
    {
        $r->validate(['file' => 'required|file|max:5120|mimes:xlsx,csv,txt']);
        $f = $r->file('file');
        $ext = strtolower($f->getClientOriginalExtension());
        $path = $f->storeAs('imports', now()->format('Ymd-His').'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $f->getClientOriginalName()), 'local');
        try {
            $parsed = $svc->parse(storage_path('app/private/'.$path), $ext === 'txt' ? 'csv' : $ext);
        } catch (\Throwable $e) {
            return back()->with('error', 'The file could not be read: '.$e->getMessage());
        }
        if (! $parsed['rows']) {
            return back()->with('error', implode(' ', $parsed['notes']) ?: 'No rows found.');
        }
        $batch = ImportBatch::create([
            'original_filename' => $f->getClientOriginalName(), 'stored_path' => $path, 'rows' => $parsed['rows'],
            'result' => ['notes' => $parsed['notes']], 'uploaded_by' => $r->user()->id,
        ]);
        ActivityLog::record('import_uploaded', $batch);

        return redirect()->route('import.preview', $batch);
    }

    public function preview(ImportBatch $batch)
    {
        return view('import.preview', ['batch' => $batch, 'competitors' => Competitor::orderBy('name')->get()]);
    }

    public function commit(Request $r, ImportBatch $batch, ImportService $svc)
    {
        abort_if($batch->status === 'committed', 409, 'This import was already completed.');
        $in = $r->input('rows', []);
        $rows = [];
        foreach ($batch->rows as $i => $orig) {
            $e = $in[$i] ?? [];
            $orig['include'] = ! empty($e['include']);
            $orig['name'] = trim($e['name'] ?? $orig['name']);
            $orig['thehub_url'] = trim($e['thehub_url'] ?? $orig['thehub_url']);
            foreach ($orig['links'] as $cid => $url) {
                $v = trim($e['links'][$cid] ?? '');
                $orig['links'][$cid] = ($v === '' || strcasecmp($v, 'not found') === 0) ? null : $v;
            }
            $rows[] = $orig;
        }
        $res = $svc->commit($rows);
        $batch->update(['status' => 'committed', 'committed_at' => now(), 'result' => $res + ['notes' => $batch->result['notes'] ?? []]]);
        ActivityLog::record('import_committed', $batch, ['products' => $res['products'], 'links' => $res['links']]);

        return redirect()->route('import')->with('ok', "Imported {$res['products']} products and {$res['links']} competitor links. Checks start within a minute.")
            ->with('import_messages', $res['messages']);
    }
}
