<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ProductSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Products to and from a spreadsheet: download them all, or upload a CSV,
 * check the preview, then confirm.
 */
class ProductImportController extends Controller
{
    private const DISK = 'local';

    private const FOLDER = 'product-imports';

    public function __construct(private readonly ProductSpreadsheet $spreadsheet) {}

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            $this->spreadsheet->export($out);
            fclose($out);
        }, 'products-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            $this->spreadsheet->template($out);
            fclose($out);
        }, 'product-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The upload form, or the preview of the file just uploaded.
     */
    public function create(Request $request): View
    {
        $upload = $request->session()->get('product_import');
        $path = $upload ? self::FOLDER.'/'.$upload['token'].'.csv' : null;
        $plan = $path && Storage::disk(self::DISK)->exists($path)
            ? $this->spreadsheet->plan(Storage::disk(self::DISK)->get($path), (bool) $upload['create_missing'])
            : null;

        return view('admin.product-import', [
            'columns' => ProductSpreadsheet::COLUMNS,
            'maxRows' => ProductSpreadsheet::MAX_ROWS,
            'plan' => $plan,
            'filename' => $upload['filename'] ?? null,
            'createMissing' => (bool) ($upload['create_missing'] ?? true),
        ]);
    }

    /**
     * Upload: keep the file and show what importing it would do.
     */
    public function preview(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/x-csv'],
        ], [
            'file.required' => 'Choose a CSV file to upload.',
            'file.mimes' => 'Upload a CSV file. In Excel: File → Save As → CSV UTF-8. In Google Sheets: File → Download → CSV.',
            'file.mimetypes' => 'Upload a CSV file. In Excel: File → Save As → CSV UTF-8. In Google Sheets: File → Download → CSV.',
            'file.max' => 'The file must be 5 MB or smaller.',
        ]);

        $this->forgetUpload($request);
        $this->pruneOldUploads();

        $file = $request->file('file');
        Storage::disk(self::DISK)->put(self::FOLDER.'/'.($token = Str::random(40)).'.csv', (string) file_get_contents($file->getRealPath()));
        $request->session()->put('product_import', [
            'token' => $token,
            'create_missing' => $request->boolean('create_missing'),
            'filename' => $file->getClientOriginalName(),
        ]);

        return redirect()->to(backpack_url('product/import'));
    }

    public function confirm(Request $request): RedirectResponse
    {
        $upload = $request->session()->get('product_import');
        $path = $upload ? self::FOLDER.'/'.$upload['token'].'.csv' : null;

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            Alert::warning('That upload has expired. Please upload the file again.')->flash();

            return redirect()->to(backpack_url('product/import'));
        }

        $result = $this->spreadsheet->apply(Storage::disk(self::DISK)->get($path), (bool) $upload['create_missing']);

        if (isset($result['errors'])) {
            // Something changed since the preview: show it again with the problems.
            Alert::error($result['errors'][0])->flash();

            return redirect()->to(backpack_url('product/import'));
        }

        $this->forgetUpload($request);

        $parts = [];
        if ($result['created']) {
            $parts[] = $result['created'].' added';
        }
        if ($result['updated']) {
            $parts[] = $result['updated'].' updated';
        }
        if ($result['unchanged']) {
            $parts[] = $result['unchanged'].' unchanged';
        }
        $extra = array_filter([
            $result['newCategories'] ? $result['newCategories'].' new '.Str::plural('category', $result['newCategories']) : null,
            $result['newBrands'] ? $result['newBrands'].' new '.Str::plural('brand', $result['newBrands']) : null,
        ]);

        Alert::success('Import done: '.(implode(', ', $parts) ?: 'nothing to change').'.'.($extra ? ' Also created '.implode(' and ', $extra).'.' : '').
            ($result['created'] ? ' Add photos to new products before publishing them.' : ''))->flash();

        return redirect()->to(backpack_url('product'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forgetUpload($request);

        return redirect()->to(backpack_url('product/import'));
    }

    private function forgetUpload(Request $request): void
    {
        $upload = $request->session()->pull('product_import');
        if ($upload) {
            Storage::disk(self::DISK)->delete(self::FOLDER.'/'.$upload['token'].'.csv');
        }
    }

    /**
     * Uploads someone previewed but never confirmed.
     */
    private function pruneOldUploads(): void
    {
        $disk = Storage::disk(self::DISK);
        foreach ($disk->files(self::FOLDER) as $file) {
            if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }
}
