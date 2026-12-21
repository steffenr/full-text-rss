# Extraction

The extractor turns a fetched HTML page into an article: body, metadata and
cleaned HTML. It lives in `app/Domain/Extraction` and knows nothing about HTTP.

## Pipeline

`ArticleExtractor` orchestrates these pieces:

| Step | Class |
| --- | --- |
| Apply a site pattern, if one matches | `PatternApplicator`, `PatternResult` |
| Detect the body automatically | `BodyDetector`, `Candidate`, `CandidateScorer` |
| Clean the chosen content | `ContentCleaner` |
| Normalise URLs, images, links and footnotes | `UrlAbsolutizer`, `ImageNormalizer`, `LinkHandler`, `Footnotes` |
| Read title, author, date and language | `MetadataExtractor`, `LanguageDetector` |
| Follow and append next pages (max 3) | `MultiPageAssembler` |
| Detect native ads | `NativeAdDetector` |
| Sanitise output | `Sanitizer` (contract), Symfony implementation in `app/Infrastructure/Sanitizer` |
| Carry options and result | `ExtractionOptions`, `ExtractionResult`, `ParserName`, `DebugMode` |

The flow diagram is in
[docs-site/architecture.md](../../docs-site/architecture.md#how-an-article-is-extracted).
A site pattern is the precise tool; without one, the scorer rates candidate
blocks by text density, link density and structure.

## Site patterns

Pattern matching and directive handling is described in [patterns](patterns.md)
and [docs-site/site-patterns.md](../../docs-site/site-patterns.md).

## Sanitising

`FTR_XSS_FILTER` decides whether item HTML is sanitised (`true` is recommended
on public instances). Never bypass the `Sanitizer` contract with ad-hoc string
stripping.

## Extraction parity gate

The `tests/Parity` suite compares this extractor with the legacy application,
used strictly as a black-box oracle:

- Legacy code runs from a gitignored `.oracle/` directory and is **never read,
  copied into `app/` or committed**. This is a clean-room project.
- Fixtures are `page.html`, `legacy.json` and `expectations.json` under
  `tests/Fixtures/parity/`; `expectations.json` holds hand-labelled
  `boilerplate_markers` and `min_recall`.
- Capture with `php artisan ftr:parity:capture tests/Fixtures/parity/urls.txt`
  (`app/Console/Commands/CaptureParityFixtures.php`); re-capturing keeps the
  hand labels.
- Run with `php artisan test --testsuite=Parity`. Every fixture needs token
  recall >= `min_recall` (default 0.85), exact metadata, and none of its markers
  in the output.
- Tune the extractor, never the fixtures or thresholds.
- Golden feed and JSON output lives in `tests/Golden/`.

The README's "Extraction parity gate" section explains how to stand the oracle
up (PHP 7.4 via DDEV or Docker).
