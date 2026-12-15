# Usage and parameters

Two endpoints do the work. Both accept `GET` and `POST`.

| Endpoint | In | Out |
| --- | --- | --- |
| `/feed` | A feed URL or an article URL | RSS 2.0 by default, or JSON |
| `/extract` | One page URL, or raw HTML you supply | One flat JSON object |
| `/health` | nothing | Liveness JSON with the running version |

The classic paths `/makefulltextfeed.php` and `/extract.php` are kept as aliases, so older readers, bookmarklets and
scripts continue to work. New integrations should use the shorter paths.

## The easy way: the builder

Open the root page of your installation. Paste a feed or article address, choose options, press **Preview items** and
copy the generated feed URL into your reader. The builder can also save named presets, which are stored in your browser
only.

## Building a URL by hand

```text
https://rss.example.com/feed?url=https://example.com/feed.xml&max=5
```

Put the address of the original feed in `url`. Remember to URL-encode it if it has a query string of its own. A bare
host name gets `http://` added, `sec://` becomes `https://` and `feed://` becomes `http://`.

## Request parameters

| Parameter | Values | Effect |
| --- | --- | --- |
| `url` | address | Feed or page to convert. Required. |
| `max` | number | Items to return, limited by `FTR_MAX_ENTRIES` and a hard cap of 50. |
| `links` | `preserve`, `footnotes`, `remove` | What happens to links in the text. |
| `images` | `0` or `1` | Keep or drop images. |
| `content` | `0` or `1` | Include the full content. |
| `summary` | `0` or `1` | Add a short excerpt. |
| `exc` | `0` or `1` | Drop items whose extraction failed. |
| `xss` | `0` or `1` | Sanitise HTML. Ignored if the server forces it. |
| `html` | `0` or `1` | Treat the result as HTML in the output. |
| `lang` | `0` to `3` | None, declared, declared else detected, detected else declared. |
| `format` | `json` | JSON instead of RSS. |
| `callback` | identifier | With `format=json`, wraps the JSON for JSONP. |
| `parser` | `libxml`, `html5php` | Choose the HTML parser. |
| `accept` | `auto`, `feed`, `html` | Force treating the URL as a feed or a page. |
| `use_effective_url`, `use_extracted_title` | `0` or `1` | Final-URL links and page titles. |
| `debug` | `1`, `rawhtml`, `parsedhtml` | Plain-text diagnostics, if the server allows it. |

Unknown parameters are ignored and malformed values fall back to the configured default, so a slightly wrong URL never
produces a server error. The old parameters `key`, `hash` and `key_redirect` are accepted and ignored.

`/extract` additionally takes `inputhtml`, up to 2 MB of HTML to process instead of fetching a URL.

## Responses

- **RSS 2.0.** `text/xml` with the usual content, Dublin Core and media namespaces. Items carry title, link,
  description, full content, author, dates, language, categories and media thumbnails where available.
- **Feed JSON.** The same tree as JSON, `application/json`.
- **Simple JSON** from `/extract`: `title`, `excerpt`, `date`, `author`, `language`, `url`, `effective_url`, `domain`,
  `word_count`, `content` plus Open Graph and Twitter fields. Missing values are `null`, never absent.
- **JSONP.** `application/javascript`, only together with `format=json`. The callback must be a plain dotted
  identifier of at most 128 characters.

The feed endpoint answers conditional requests with `ETag` and `Last-Modified`, so readers can use 304 responses.

## Errors

| Situation | Status |
| --- | --- |
| Service disabled | 503 |
| `url` missing | 400, `No URL supplied` |
| `url` unusable | 400, `Invalid URL supplied` |
| URL blocked by policy | 403 with the configured message |
| `inputhtml` larger than 2 MB | 413 |
| Too many requests | 429 |

Errors are plain text. Bad user input never causes a 500.

## Code examples

```bash
# RSS to a file
curl -G 'https://rss.example.com/feed' \
  --data-urlencode 'url=https://example.com/feed.xml' \
  --data-urlencode 'max=10' -o full.xml

# One article as JSON
curl -G 'https://rss.example.com/extract' \
  --data-urlencode 'url=https://example.com/some-article' | jq .title
```

```php
$response = Http::get('https://rss.example.com/extract', [
    'url' => 'https://example.com/some-article',
]);

$article = $response->json();
echo $article['title'], ' (', $article['word_count'], ' words)';
```

## Limits worth knowing

- Every item costs one outbound request, so fewer items means a faster feed.
- Multi-page articles are followed for up to three pages.
- Responses from websites are size-limited.
- Requests are rate limited per client address.
