# Watheeq ERP — Release v8.6

**Theme: the text the browser writes is bilingual too — and a test that keeps it that way.**

v8.5 translated everything the server *prints*. Confirm dialogs, toasts, alerts and
the rows JavaScript injects are written **after** the page rendered, so they kept
showing Arabic in English mode. This release moves them onto the same dictionary,
removes the old client-side toggle that duplicated it, and adds a guard test that
fails the suite if Arabic ever reaches the browser directly again.

## What changed

### 1. Confirm dialogs and inline handlers

```blade
onsubmit="return confirm('{{ t('هل أنت متأكد من حذف هذا المستخدم؟') }}')"
```

The handler keeps its JavaScript shape; only the text between the quotes is
rendered by the server. Where an action label is dynamic it becomes a placeholder:

```blade
onsubmit="return confirm('{{ t('تأكيد: :action للشيك رقم :no؟ سيتم ترحيل القيد المحاسبي المناسب.',
    ['action' => $labels[$next][0], 'no' => $chq->cheque_no]) }}')"
```

The cheque status action labels (`إيداع بالبنك`, `تم الصرف`, `مرتجع`, …) are now
translated where they are defined, so the dialog and the button agree.

### 2. JavaScript-generated text

Two forms, chosen by where the string lands:

| Where | How |
| --- | --- |
| a JavaScript value (`alert`, `innerText`, an injected `innerHTML`, a config field) | `@json(t('…'))` — a properly quoted JS string, HTML escaping avoided |
| HTML text inside a template literal | `${@json(t('…'))}` |
| an HTML attribute inside a template literal (`placeholder`, `title`, `alt`) | `{{ t('…') }}` |

```js
status.innerHTML = @json(t('<span>✓</span> القيد متوازن ومطابق لمعايير المحاسبة'));
badge.innerText = `${@json(t('غير متوازن'))}(${@json(t('فارق:'))}${diff.toFixed(2)})`;
```

Settings and reports that build a catalogue in JavaScript (the report grid,
role titles, AI assistant replies, print header/notes defaults) use the same
rule, so their titles switch language with the rest of the page.

### 3. One translation path

`layouts/app.blade.php` carried a legacy `watheeqDict` (38 Arabic→English pairs)
and an `applyLanguage()` that rewrote navigation labels on load. It duplicated the
server dictionary and could overwrite a correct translation with its own wording.
It is gone; the language switch remains the server route it already was.

The shared scanner script (`public/js/watheeq-scanner.js`) now reads
`window.WatheeqI18n`, rendered once in the layout from the same dictionary:

```blade
window.WatheeqI18n = { noProductByCode: @json(t('لم يتم العثور على صنف بالرمز: ')), … };
```

**New catalogue:** `lang/en/ui/scripts.php` (198 entries) — dialogs, toasts,
injected rows, the report catalogue and the scanner messages.

### 4. A guard test for script text

`tests/Feature/NoUntranslatedScriptArabicTest.php` reads every Blade view, takes
each `<script>` body and every `on*=""` handler, strips the translated calls
(`t(…)`, `@json(t(…))`, with arguments and nested parentheses) and the submitted
`value="…"` payloads, then fails on any Arabic left over, naming file and line.

Three kinds of Arabic are legitimate and are marked `@data` on the line: a stored
unit value (`'قطعة'`), and the Arabic question keywords the assistant matches
alongside their English equivalents. Everything else must be translated.

### 5. End-to-end coverage of the grid forms

`e2e/flows4.py` posts the payloads the JavaScript grids actually emit:

* **multi-row invoice** — `items[n][product_id|name|qty|price|unit]`, three rows;
  asserts three stored line items, subtotal equal to the row sum, tax at the
  tenant rate, grand total = net + tax, stock decremented per row, and that a
  reversal puts the stock back;
* **stock count** — `counts[<product_id>]`; asserts each counted quantity is
  applied, then restores the fixture quantities.

`e2e/en_script_check.py` renders 17 pages in English mode and fails if any script
block or handler still carries Arabic. `e2e/cleanup.php` closes out the invoices a
run creates by reversing them (posted entries are immutable by database trigger,
so test documents are reversed, never deleted) and prints the ledger balance.

## Verification (this release)

| Check | Result |
| --- | --- |
| `php artisan test --compact` | **176 passed** (12,104 assertions) |
| `php artisan ui:extract` | **3,687 phrases, 0 missing, 0 files** |
| `e2e/en_script_check.py` | **17 pages, 0 with Arabic JavaScript** |
| `e2e/en_check.py` | **7 checks, 0 failed** |
| `e2e/flows4.py` (invoice + stock-count grids) | **11 checks, 0 failed** |
| `e2e/sweep.py` | **79 routes, 78 × 200** (only the invented `/reports/trial-balance` 404s) |
| Ledger after the grid flows | debit 18,864.320 = credit 18,864.320, every entry balanced |

## Still needs a human sign-off

Unchanged from v8.5: physical/thermal printing, live ISTD submission, MFA
enrolment, SMS/email delivery and two-user concurrency cannot be exercised on this
machine (N-01…N-07). Everything above is automated and reproducible.
