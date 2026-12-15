# D01 — Chart of accounts and posting rules reviewed

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Lead accountant
- **Date:** ____________
- **Supporting reference:** ____________

> This pack collects the evidence. It is not a signature and does not move the
> gate out of `UNSIGNED`; only the register row in `docs/signoffs/README.md`
> changed by the signer does that.

## Scope

Tenant 1, company "الشركة" (single company), fiscal year 2026 (1 Jan – 31 Dec,
status `open`). The review covers the mapping of every **posting role** to exactly
one account in the tenant's chart, the sign convention used to maintain
`accounts.balance`, and whether any control account is shared between modules.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Every posting role resolves | `AccountResolver::missingRoles(1)` | **0 missing** across 27 roles |
| Posting rules provisioned | `posting_rules` where `tenant_id = 1` | **27 rows** |
| Base chart present | `accounts` for tenant 1 | 23 rows; the 5 remaining base codes (`108`, `109`, `110`, `402`, `507`) are provisioned by `ensureDefaults()` on the first post |
| Suite green | `php artisan test --compact` | **237 passed, 13,592 assertions, exit 0** |
| Bilingual labels | `php artisan ui:extract` | 4,075 phrases, **0 missing** |

Role resolution is exercised by `tests/Feature/TransactionPostingTest.php` and the
phase suites; a route or role that stops resolving fails the build.

## Evidence inspected

- [ ] `app/Services/Accounting/AccountResolver.php` — `DEFAULT_RULES`, `BASE_ACCOUNTS`, `account()`, `missingRoles()`
- [ ] `docs/handover/04-chart-of-accounts.md` — roles, sign convention, go-live conditions
- [ ] `docs/POSTING-MANUAL.md` — the entry each module produces
- [ ] `php artisan tinker` extract of `posting_rules` and `accounts` for tenant 1
- [ ] Trial balance for the period, printed from the system

## Role → account mapping to be confirmed

| Role | Code | Account name (tenant chart) | Confirm |
| --- | --- | --- | --- |
| cash | 101 | الصندوق الرئيسي (نقدية بالصندوق) | ☐ |
| bank | 102 | البنك العربي - الحساب الجاري التشغيلي | ☐ |
| cheques_in | 103 | شيكات برسم التحصيل | ☐ |
| receivable | 104 | الذمم المدينة (العملاء التجاريون) | ☐ |
| inventory | 105 | بضاعة المخزون والمستودع العام | ☐ |
| input_tax | 106 | ضريبة المدخلات القابلة للاسترداد | ☐ |
| accumulated_depreciation | 107 | مجمع إهلاك الأصول الثابتة | ☐ |
| fixed_asset | 108 | الأصول الثابتة (التكلفة) | ☐ |
| work_in_progress | 109 | إنتاج تحت التشغيل | ☐ |
| retention_receivable | 110 | محتجزات مستحقة لدى العملاء | ☐ |
| payable | 201 | الذمم الدائنة (الموردين والشركاء) | ☐ |
| cheques_out | 202 | شيكات مؤجلة الدفع | ☐ |
| output_tax | 203 | أمانات ضريبة المبيعات المستحقة | ☐ |
| salaries_payable | 204 | رواتب مستحقة الدفع | ☐ |
| ssc_payable | 205 | مستحقات الضمان الاجتماعي | ☐ |
| income_tax_payable | 206 | ضريبة دخل الرواتب المستحقة | ☐ |
| other_deductions_payable | 207 | استقطاعات موظفين أخرى | ☐ |
| retained_earnings | 302 | الأرباح المحتجزة (المبقاة) | ☐ |
| revenue | 401 | إيرادات المبيعات والخدمات | ☐ |
| cogs | 501 | تكلفة البضاعة المباعة | ☐ |
| salaries_expense | 502 | مصاريف الرواتب والأجور | ☐ |
| rent_expense | 503 | مصاريف إيجار | ☐ |
| utilities_expense | 504 | كهرباء ومياه واتصالات | ☐ |
| general_expense | 505 | مصاريف تسويق وضيافة | ☐ |
| depreciation_expense | 506 | مصروف إهلاك الأصول | ☐ |
| gain_on_disposal | 402 | أرباح بيع الأصول الثابتة | ☐ |
| loss_on_disposal | 507 | خسائر بيع الأصول الثابتة | ☐ |

## Result

- [ ] Accepted — the mapping and sign convention are correct for this tenant
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| `fiscal_periods` currently holds **0** rows: the accountant must open the 2026 periods (or confirm periods are implied) before the first posting run. | Lead accountant | Before go-live |
| Renumbered mappings, if any, must be changed in **posting rules**, not in the chart, so no module posts to a renumbered code by accident. | Lead accountant | Before go-live |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
