# Watheeq ERP — Release v8.0

**Date** 4 December 2026 · **Tests** 163 passed

## §16-02 — the bilingual sweep now has an engine

The remaining work for a fully English interface was 3,500+ Arabic phrases
spread over 76 screens. Rewriting each view with per-screen keys would have
duplicated every shared label; instead the interface now has a dictionary layer:

- **`t('...')`** (`App\Support\Ui`) — Arabic is the source language written in
  the views; `lang/en/ui.php` and `lang/en/ui/*.php` map each Arabic phrase to
  English. An untranslated phrase falls back to its Arabic source, so the
  interface never prints a raw key. In Arabic the source is returned as-is
  (with `lang/ar/ui.php` available for overrides such as plural forms).
- **Translate once, use everywhere.** "حفظ" → "Save" applies on every screen
  that renders the same phrase.
- **Measurable backlog.** `php artisan ui:extract` scans all views and their
  visible attributes, writes `storage/app/ui-missing.txt` grouped by screen,
  and prints how many phrases are covered and how many occurrences remain.

Converted in this release (Arabic source → `t()` calls):

| Screen | Phrases converted |
|---|---|
| `layouts/app.blade.php` — header, company switcher, user menu, main nav, quick tools, settings menu, footer | 76 |
| Customer statement | 36 |
| Stock ledger | 37 |
| Cheque portfolio report | 29 |
| Aging report | 24 |
| Account statement | 21 |
| Setup wizard | 20 |
| Login + MFA | 11 |

That is 301 translated phrases and 254 `t()` call sites. The remaining backlog
is reported by `ui:extract` (≈3,000 occurrences) and is pure translation work:
no further architecture is needed, and each screen converted is independently
shippable.

## Session locale is unchanged

`SetLocaleMiddleware` still decides the locale on the server, the document
direction still follows it, and the switcher still posts through
`erp.language.switch`. The dictionary only changes how a phrase is looked up,
never who decides the language.

## Tests added

`BilingualUiTest` — dictionary parity (every English value is non-empty and free
of Arabic), Arabic/English lookup, fallback for untranslated phrases,
placeholder replacement, the shell's use of `t()` instead of raw Arabic, and
the extract command's report.

## Upgrade

No schema change and no SQL script in this release. Upload the code, then
`php artisan view:clear && php artisan view:cache` on the server.
