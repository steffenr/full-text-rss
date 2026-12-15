# Site patterns

The automatic extractor handles most pages. When it picks the wrong block, includes a sidebar, or misses the author, a
**site pattern** fixes it for one website. A pattern is a short text file of directives that say where the article is
and what to throw away.

## Where patterns live

| Folder | Content | Managed by |
| --- | --- | --- |
| `site_config/standard/` | The community pattern collection | The admin importer. It mirrors upstream, so files dropped upstream disappear here too. |
| `site_config/custom/` | Your additions and overrides | You. The importer never touches it. |

For a given host, directives from `custom/` win over `standard/` one by one. You can override a single line without
copying the whole file. The community collection is not bundled with this project. You import it yourself, and should
check its licence before redistributing it.

## Which pattern applies to a page

Files are named after the host, for example `example.com.txt`. Lookup goes from the most specific to the general: the
exact host, a leading-dot form, then wildcard and parent domains. Matching files are merged with the most specific
winning.

## A small example

```text
# example.com.txt
title: //h1[@class='headline']
body: //div[@id='article-body']
author: //span[@class='byline']
date: //time/@datetime

strip_id_or_class: related-posts
strip_id_or_class: newsletter-signup
strip: //aside

test_url: https://example.com/2024/some-article
```

## Common directives

| Directive | Purpose |
| --- | --- |
| `title`, `body`, `author`, `date` | XPath expressions that locate each part |
| `strip` | Remove elements matching an XPath |
| `strip_id_or_class` | Remove elements by id or class name |
| `strip_image_src` | Remove images whose address contains a string |
| `single_page_link`, `next_page_link` | Follow multi-page articles |
| `find_string`, `replace_string` | Text replacement before parsing |
| `http_header` | Send extra headers, for example a cookie or referer |
| `if_page_contains` | Apply a rule only when the page contains a string |
| `native_ad_clue` | Mark blocks as native advertising |
| `parser` | Prefer `libxml` or `html5php` for this site |
| `tidy`, `prune`, `autodetect_on_failure` | Cleanup and fallbacks |
| `insert_detected_image` | Add a detected lead image to the text |
| `test_url` | A sample page used by the admin test tool |

## The admin tools

After you [set an admin password](/configuration#admin-password), sign in at `/admin/login`:

1. **Patterns → Import upstream** shows a preview of what would change before you apply it. Run it once after
   installing and now and then afterwards.
2. **Patterns → New** or **Edit** lets you write a pattern in the browser.
3. **Test** runs the extractor on a real URL with your pattern and shows the result right away, so you can adjust and
   try again without touching a feed reader.

Patterns are plain files, so you can also edit them on disk or keep `site_config/custom` in version control.
