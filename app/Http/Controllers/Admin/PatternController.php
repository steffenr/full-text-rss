<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\ManagePatterns\DeletePattern;
use App\Application\ManagePatterns\ListPatterns;
use App\Application\ManagePatterns\SavePattern;
use App\Application\ManagePatterns\TestPattern;
use App\Domain\SitePattern\HostMatcher;
use App\Domain\SitePattern\PatternParseError;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatternRequest;
use App\Infrastructure\Patterns\PatternFileParser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PatternController extends Controller
{
    public const string HOST = '/^(?:\*\.|\.)?[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/';

    public function index(Request $request, ListPatterns $patterns): View
    {
        $query = $request->query('q');
        $query = is_string($query) ? $query : null;

        return view('admin.patterns.index', ['rows' => $patterns->handle($query), 'query' => $query]);
    }

    public function create(Request $request, HostMatcher $matcher): RedirectResponse
    {
        $host = $request->query('host');
        $host = is_string($host) ? $matcher->normalise($host) : '';

        if (preg_match(self::HOST, $host) !== 1) {
            return redirect()->route('admin.patterns.index')->withErrors(['host' => 'Enter a host name such as example.com.']);
        }

        return redirect()->route('admin.patterns.edit', $host);
    }

    public function edit(string $host, PatternRepository $patterns, PatternFileParser $parser): View
    {
        $source = $patterns->sourceOf($host) ?? '';

        return view('admin.patterns.edit', [
            'host' => $host,
            'info' => $patterns->describe($host),
            'source' => $source,
            'directives' => $source === '' ? [] : ListPatterns::directivesUsed($parser->parse($source)),
            'parsed' => $source === '' ? SitePattern::empty() : $parser->parse($source),
        ]);
    }

    public function update(PatternRequest $request, string $host, SavePattern $save): RedirectResponse
    {
        try {
            $save->handle($host, $request->content());
        } catch (PatternParseError $exception) {
            if ($exception->errors === []) {
                abort(404);
            }

            throw ValidationException::withMessages(['content' => $exception->errors]);
        }

        return redirect()->route('admin.patterns.edit', $host)->with('status', 'Pattern for '.$host.' saved.');
    }

    public function destroy(string $host, DeletePattern $delete): RedirectResponse
    {
        try {
            $delete->handle($host);
        } catch (PatternParseError) {
            abort(404);
        }

        return redirect()->route('admin.patterns.index')->with('status', 'Custom pattern for '.$host.' deleted.');
    }

    public function test(string $host): View
    {
        return view('admin.patterns.test', ['host' => $host, 'report' => null, 'url' => '', 'content' => null]);
    }

    public function run(Request $request, string $host, TestPattern $test): View
    {
        $input = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'content' => ['nullable', 'string', 'max:65536'],
        ]);

        try {
            $url = Url::fromUserInput($request->string('url')->toString());
        } catch (InvalidUrl) {
            throw ValidationException::withMessages(['url' => 'Enter a complete http(s) URL.']);
        }

        $content = isset($input['content']) && is_string($input['content']) ? $input['content'] : null;

        return view('admin.patterns.test', [
            'host' => $host,
            'url' => (string) $url,
            'content' => $content,
            'report' => $test->run($host, $url, $content),
        ]);
    }
}
