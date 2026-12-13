<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\ManagePatterns\ImportPatterns;
use App\Http\Controllers\Controller;
use App\Infrastructure\Patterns\GithubPatternImporter;
use App\Infrastructure\Patterns\PatternImportError;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Download → preview diff → apply. The archive is kept under storage between
 * the two steps (keyed by its hash in the session) and deleted after apply.
 */
final class PatternImportController extends Controller
{
    private const string SESSION_KEY = 'pattern_import';

    public function index(ImportPatterns $import): View
    {
        return $this->page($import);
    }

    public function preview(Request $request, GithubPatternImporter $importer, ImportPatterns $import): View|RedirectResponse
    {
        $this->clearStored();

        try {
            $bytes = $importer->fetchArchive($this->source());
            $hash = hash('sha256', $bytes);
            $path = $this->storedPath($hash);
            file_put_contents($path, $bytes);
            $diff = $import->preview($path);
        } catch (PatternImportError $error) {
            $this->clearStored();

            return redirect()->route('admin.patterns.import')->withErrors(['archive' => $error->getMessage()]);
        }

        $request->session()->put(self::SESSION_KEY, $hash);

        return $this->page($import, $diff);
    }

    public function apply(Request $request, ImportPatterns $import): RedirectResponse
    {
        $hash = $request->session()->pull(self::SESSION_KEY);

        if (! is_string($hash) || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1 || ! is_file($this->storedPath($hash))) {
            return redirect()->route('admin.patterns.import')->withErrors(['archive' => 'Preview the archive before applying it.']);
        }

        try {
            $diff = $import->preview($this->storedPath($hash));
            $import->apply($diff, $this->source());
        } catch (PatternImportError $error) {
            return redirect()->route('admin.patterns.import')->withErrors(['archive' => $error->getMessage()]);
        } finally {
            $this->clearStored();
        }

        return redirect()->route('admin.patterns.index')->with('status', sprintf(
            'Imported upstream patterns: %d added, %d changed, %d removed.',
            count($diff->added),
            count($diff->changed),
            count($diff->removed),
        ));
    }

    private function page(ImportPatterns $import, mixed $diff = null): View
    {
        return view('admin.patterns.import', [
            'source' => $this->source(),
            'last' => $import->lastImport(),
            'diff' => $diff,
        ]);
    }

    private function source(): string
    {
        return config()->string('site-patterns.upstream_archive');
    }

    private function storedPath(string $hash): string
    {
        $directory = storage_path('app/pattern-import');

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        return $directory.'/'.$hash.'.zip';
    }

    private function clearStored(): void
    {
        foreach (glob(storage_path('app/pattern-import').'/*.zip') ?: [] as $file) {
            @unlink($file);
        }
    }
}
