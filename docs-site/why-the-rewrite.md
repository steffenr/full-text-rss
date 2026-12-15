# Why the rewrite

Many feeds publish only a teaser. A full-text feed proxy fetches every article behind those teasers, pulls out the
readable text and serves the feed again with the whole article inside. This project does exactly that, and it started
life as a rebuild of an existing tool. This page explains why a rebuild was worth it and what it set out to achieve.

## The problem with the old code

The original application did its job well for many years, but it carried the habits of its era:

- **Global state everywhere.** Settings lived in one global options object that any file could read or change. Nothing
  could be tested in isolation, and behaviour depended on include order.
- **No namespaces, no autoloading.** Files pulled in other files by hand. Adding a feature meant knowing where in that
  chain to hook in.
- **Bundled third-party code.** Feed parsing, HTML parsing and sanitising libraries were copied into the tree, then
  drifted from upstream and stopped receiving fixes.
- **Configuration was executable PHP.** A `custom_config.php` file was evaluated at runtime, so a settings file was also
  a place where arbitrary code could run.
- **It targets a PHP that no longer gets patches.** Running it on a current PHP release is a fight against deprecations.

None of that is a criticism of the people who wrote it. It is what well-intentioned PHP looked like before Composer,
strict types and dependency injection became normal.

## What the rebuild changes

| Concern | Before | Now |
| --- | --- | --- |
| Runtime | PHP 5-era code | PHP 8.5 with strict types |
| Structure | Procedural scripts | Domain, application and infrastructure layers on Laravel 13 |
| Dependencies | Copied into the repository | Installed and updated through Composer |
| Settings | Executed PHP file | Environment variables read into typed config |
| Outbound requests | Any address | Private, loopback and link-local targets are refused |
| Admin | Password in a config file | Bcrypt hash, throttled login, new interface |
| Quality gate | Manual checking | Static analysis, formatter, automated tests, a parity suite |
| Deployment | Copy files to a PHP host | One Docker image for amd64 and arm64 |

## Goals

1. **Keep the contract.** The same endpoints, parameters and response shapes, so a feed reader pointed at the old
   server keeps working after you swap in this one. See [Usage](/usage) and [Migrating](/migrating).
2. **Extract as well as before.** Article quality on ordinary news and blog pages should not regress. A parity test
   compares results with the original on recorded pages.
3. **Be easy to run.** No database server, no queue worker, no cache daemon. A file cache and a single container are
   enough.
4. **Be safe on a public server.** The tool fetches arbitrary URLs for strangers, which is a security-sensitive job.
   The design starts from that assumption.
5. **Be pleasant to change.** Clear layers and tests mean a new extraction rule or output format is a small, local
   change.

## Non-goals

- Byte-identical output. Whitespace and element order may differ; the aim is the same meaning.
- Executing JavaScript. Pages that only render their text in the browser are out of reach.
- A multi-user hosted service with accounts and billing.
- Shipping the community site-pattern collection inside the repository. You import it yourself, see
  [Site patterns](/site-patterns).

## A clean-room implementation

This is an independent implementation. The original served only as a black box: what it accepts, what it returns, and,
for the parity test, what it produces for the same input. Its source code was not read for this project and nothing was
copied from it. The project is licensed under the AGPL-3.0-only, and anyone running a modified copy as a network
service must offer their users the source.

Next: [how the new code is organised](/architecture).
