# Watheeq ERP — Release v8.5

**Theme: every runtime message and every label is bilingual.**

v8.0–v8.2 gave the interface an Arabic→English dictionary and converted the
screens. This release closes the last places where English users still met
Arabic: the messages the server *raises* (flash notices, validation errors,
exception text) and the labels that Blade *computes* rather than prints as
plain text.

## What changed

### 1. Runtime messages are translated at their source (222 call sites, 33 files)

Every flash notice, validation message and exception raised by a controller,
middleware or service is now wrapped in `t()`:

```php
return redirect()->route('erp.invoices')->with(
    'success',
    t('تم حفظ الفاتورة (:no) وترحيل القيد المحاسبي وحركة المخزون بدقة!', ['no' => $inv->invoice_no])
);
```

Interpolated sentences use named placeholders, so the English can reorder words
and re-format numbers without losing the values. Arabic rendering is unchanged —
`t()` returns the Arabic source when the locale is `ar`.

**New catalogue:** `lang/en/ui/messages.php` (~300 entries) covering accounts,
setup and sign-in, invoices and vouchers, POS, banking and cheques, procurement,
HR and payroll, the fiscal calendar, JoFotara, and the accounting engine
(balanced-entry, credit-limit, stock, period-close and serial-number rules).

### 2. Labels glued to a value are translated too

A screen that prints `العدد: {{ count($rows) }}` presents one text node the old
extractor could not read, so the Arabic never reached the dictionary. Every such
run is now wrapped individually and the value keeps its place:

```blade
{{ t('العدد:') }} {{ count($invoices) }}
```

**New catalogue:** `lang/en/ui/labels.php` (~150 entries) for these fragments —
`العدد:` / `السعر مقابل` / `ضريبة المبيعات (` and similar prefixes and suffixes.

### 3. Enumerations chosen in PHP are translated

Status, document-type, payment-method and priority labels are picked inside
expressions (`$inv->status === 'paid' ? 'مدفوعة' : 'غير مدفوعة'`). Each output
literal is now `t()`-wrapped while the comparison keeps its English code, so
filtering and totals are untouched:

```blade
{{ $inv->status === 'paid' ? t('مدفوعة') : t('غير مدفوعة') }}
```

Input defaults that are stored data (`old(...)` values, city/nationality
defaults, `<option value="...">` payloads) are deliberately **not** translated:
the value in the database stays stable in both languages.

### 4. The backlog report covers code, not only views

`php artisan ui:extract` now scans `app/` as well as `resources/views/`, and
reads phrases already wrapped in `t('…')`. A message added without its
translation appears in `storage/app/ui-missing.txt` instead of leaking Arabic
into the English interface.

## Verification

- `php artisan test` — **175 passed (11,503 assertions)**, including the new
  `tests/Feature/BilingualMessagesTest.php`:
  - every Arabic phrase passed to `t()` in `app/` or a view has an English entry;
  - placeholders survive translation;
  - Arabic mode still returns the Arabic source;
  - a controller flash notice is English in an English request and Arabic in an
    Arabic one.
- `php artisan ui:extract` — **3,487 translated phrases, 0 missing** across 0 files.
- Live HTTP sweep of **79 screens** in Arabic and English: 78 return 200 (the one
  404 is an invented `/reports/trial-balance` URL, not a route).
- Live English session: payment-voucher success notice renders in English, its
  validation error renders in English, the Arabic session still shows Arabic.
- Ledger after the pass: debit 6,920.000 = credit 6,920.000, 0 unbalanced entries.

## What remains Arabic in English mode (by design)

Stored business data: company and person names, chart-of-accounts titles,
department and job titles, and account/currency names the user entered. These
are records, not interface text; translating them at render would make the
ledger and statutory reports read differently from the documents they came from.

## Upgrade notes

No database migration and no configuration change. Drop the two new files into
`lang/en/ui/`, replace `app/` and `resources/views/`, then run:

```bash
php artisan view:clear
php artisan optimize:clear
```
