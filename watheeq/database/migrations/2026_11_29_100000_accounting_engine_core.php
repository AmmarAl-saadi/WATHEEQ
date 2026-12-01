<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting engine core (Phase 0/1 of the gap remediation PRD):
 *  - journal lifecycle + source/idempotency columns (ACC-01/03/04)
 *  - stock movement ledger (INV-01)
 *  - gap-free document sequences (FND-01)
 *  - append-only audit log (FND-04)
 *  - posting rules (ACC-03) and fiscal-year close metadata (ACC-02)
 *  - JOD 3-decimal precision on MySQL (FND-03)
 *  - DB-level immutability of posted ledger rows
 */
return new class extends Migration
{
    private array $moneyColumns = [
        'accounts' => ['balance'],
        'contacts' => ['balance'],
        'journal_entries' => ['total_debit', 'total_credit'],
        'journal_entry_lines' => ['debit', 'credit'],
        'invoices' => ['subtotal', 'tax_total', 'discount_total', 'grand_total'],
        'invoice_items' => ['unit_price', 'discount', 'tax', 'total'],
        'vouchers' => ['amount'],
        'cheques' => ['amount'],
        'expenses' => ['amount'],
        'products' => ['cost_price', 'sale_price', 'quantity'],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Journal lifecycle ---------------------------------------------------
        if ($driver === 'sqlite') {
            Schema::disableForeignKeyConstraints();
        }
        Schema::table('journal_entries', function (Blueprint $t) {
            $t->string('status', 20)->default('posted')->change();
        });
        if ($driver === 'sqlite') {
            Schema::enableForeignKeyConstraints();
        }

        Schema::table('journal_entries', function (Blueprint $t) {
            $t->string('source_type', 40)->nullable()->after('status');
            $t->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $t->string('source_posting_key', 120)->nullable()->unique()->after('source_id');
            $t->unsignedBigInteger('reversal_of_id')->nullable()->index()->after('source_posting_key');
            $t->timestamp('posted_at')->nullable()->after('reversal_of_id');
            $t->timestamp('reversed_at')->nullable()->after('posted_at');
            $t->string('reversal_reason', 500)->nullable()->after('reversed_at');
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversal_reason', 500)->nullable();
        });
        Schema::table('vouchers', function (Blueprint $t) {
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversal_reason', 500)->nullable();
        });

        Schema::table('fiscal_years', function (Blueprint $t) {
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('closing_entry_id')->nullable();
            $t->string('reopen_reason', 500)->nullable();
        });

        // 2. New engine tables ---------------------------------------------------
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('doc_type', 30);
            $t->unsignedSmallInteger('year');
            $t->unsignedBigInteger('next_number')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'doc_type', 'year']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->index();
            $t->unsignedBigInteger('product_id')->index();
            $t->string('movement_type', 30);      // purchase, sale, sale_return, purchase_return, adjustment
            $t->decimal('quantity', 19, 3);       // signed: + in, - out
            $t->decimal('unit_cost', 19, 4)->default(0);
            $t->decimal('total_cost', 19, 3)->default(0);
            $t->decimal('balance_after', 19, 3)->default(0);
            $t->string('warehouse', 120)->nullable();
            $t->string('source_type', 40)->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->date('movement_date');
            $t->string('notes', 255)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name', 150)->nullable();
            $t->string('action', 80)->index();
            $t->string('auditable_type', 60)->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->longText('before_json')->nullable();
            $t->longText('after_json')->nullable();
            $t->string('reason', 500)->nullable();
            $t->string('ip', 64)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->string('correlation_id', 64)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('posting_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('role', 40);
            $t->string('account_code', 20);
            $t->timestamps();
            $t->unique(['tenant_id', 'role']);
        });

        // 3. 3-decimal precision (MySQL / Postgres only; SQLite stores full precision)
        if ($driver !== 'sqlite') {
            foreach ($this->moneyColumns as $table => $cols) {
                foreach ($cols as $col) {
                    if (!Schema::hasColumn($table, $col)) {
                        continue;
                    }
                    DB::table($table)->whereNull($col)->update([$col => 0]);
                    Schema::table($table, function (Blueprint $t) use ($col) {
                        $t->decimal($col, 19, 3)->default(0)->change();
                    });
                }
            }
        }

        // 4. Provision default posting rules / accounts for existing tenants
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            \App\Services\Accounting\AccountResolver::ensureDefaults((int) $tenantId);
        }

        // 5. Immutability triggers
        $this->createTriggers($driver);
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        foreach (['trg_jel_no_update', 'trg_jel_no_delete', 'trg_je_no_delete', 'trg_je_immutable', 'trg_audit_no_update', 'trg_audit_no_delete'] as $trg) {
            try { DB::unprepared("DROP TRIGGER IF EXISTS {$trg}"); } catch (\Throwable $e) {}
        }
        Schema::dropIfExists('posting_rules');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('document_sequences');
        Schema::table('fiscal_years', function (Blueprint $t) {
            $t->dropColumn(['closed_at', 'closing_entry_id', 'reopen_reason']);
        });
        Schema::table('vouchers', function (Blueprint $t) {
            $t->dropColumn(['reversed_at', 'reversal_reason']);
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropColumn(['reversed_at', 'reversal_reason']);
        });
        Schema::table('journal_entries', function (Blueprint $t) {
            $t->dropUnique(['source_posting_key']);
            $t->dropColumn(['source_type', 'source_id', 'source_posting_key', 'reversal_of_id', 'posted_at', 'reversed_at', 'reversal_reason']);
        });
    }

    private function createTriggers(string $driver): void
    {
        $msgLine = 'القيود المرحلة غير قابلة للتعديل أو الحذف - استخدم العكس (Reversal)';
        $msgAudit = 'سجل التدقيق للإضافة فقط ولا يقبل التعديل أو الحذف';
        $posted = "('posted','reversed')";

        if ($driver === 'sqlite') {
            $stmts = [
                "CREATE TRIGGER IF NOT EXISTS trg_jel_no_update BEFORE UPDATE ON journal_entry_lines
                    WHEN (SELECT status FROM journal_entries WHERE id = OLD.journal_entry_id) IN {$posted}
                    BEGIN SELECT RAISE(ABORT, '{$msgLine}'); END",
                "CREATE TRIGGER IF NOT EXISTS trg_jel_no_delete BEFORE DELETE ON journal_entry_lines
                    WHEN (SELECT status FROM journal_entries WHERE id = OLD.journal_entry_id) IN {$posted}
                    BEGIN SELECT RAISE(ABORT, '{$msgLine}'); END",
                "CREATE TRIGGER IF NOT EXISTS trg_je_no_delete BEFORE DELETE ON journal_entries
                    WHEN OLD.status IN {$posted}
                    BEGIN SELECT RAISE(ABORT, '{$msgLine}'); END",
                "CREATE TRIGGER IF NOT EXISTS trg_je_immutable BEFORE UPDATE ON journal_entries
                    WHEN OLD.status IN {$posted} AND (
                        NEW.total_debit IS NOT OLD.total_debit OR NEW.total_credit IS NOT OLD.total_credit OR
                        NEW.date IS NOT OLD.date OR NEW.entry_no IS NOT OLD.entry_no OR
                        NEW.narration IS NOT OLD.narration OR NEW.tenant_id IS NOT OLD.tenant_id)
                    BEGIN SELECT RAISE(ABORT, '{$msgLine}'); END",
                "CREATE TRIGGER IF NOT EXISTS trg_audit_no_update BEFORE UPDATE ON audit_logs
                    BEGIN SELECT RAISE(ABORT, '{$msgAudit}'); END",
                "CREATE TRIGGER IF NOT EXISTS trg_audit_no_delete BEFORE DELETE ON audit_logs
                    BEGIN SELECT RAISE(ABORT, '{$msgAudit}'); END",
            ];
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            $sig = fn ($m) => "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$m}'";
            $stmts = [
                'DROP TRIGGER IF EXISTS trg_jel_no_update',
                "CREATE TRIGGER trg_jel_no_update BEFORE UPDATE ON journal_entry_lines FOR EACH ROW
                    BEGIN IF (SELECT status FROM journal_entries WHERE id = OLD.journal_entry_id) IN {$posted} THEN {$sig($msgLine)}; END IF; END",
                'DROP TRIGGER IF EXISTS trg_jel_no_delete',
                "CREATE TRIGGER trg_jel_no_delete BEFORE DELETE ON journal_entry_lines FOR EACH ROW
                    BEGIN IF (SELECT status FROM journal_entries WHERE id = OLD.journal_entry_id) IN {$posted} THEN {$sig($msgLine)}; END IF; END",
                'DROP TRIGGER IF EXISTS trg_je_no_delete',
                "CREATE TRIGGER trg_je_no_delete BEFORE DELETE ON journal_entries FOR EACH ROW
                    BEGIN IF OLD.status IN {$posted} THEN {$sig($msgLine)}; END IF; END",
                'DROP TRIGGER IF EXISTS trg_je_immutable',
                "CREATE TRIGGER trg_je_immutable BEFORE UPDATE ON journal_entries FOR EACH ROW
                    BEGIN IF OLD.status IN {$posted} AND (
                        NEW.total_debit <> OLD.total_debit OR NEW.total_credit <> OLD.total_credit OR
                        NEW.date <> OLD.date OR NEW.entry_no <> OLD.entry_no OR
                        NOT (NEW.narration <=> OLD.narration) OR NEW.tenant_id <> OLD.tenant_id)
                    THEN {$sig($msgLine)}; END IF; END",
                'DROP TRIGGER IF EXISTS trg_audit_no_update',
                "CREATE TRIGGER trg_audit_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW {$sig($msgAudit)}",
                'DROP TRIGGER IF EXISTS trg_audit_no_delete',
                "CREATE TRIGGER trg_audit_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW {$sig($msgAudit)}",
            ];
        } else {
            return;
        }

        foreach ($stmts as $sql) {
            try {
                DB::unprepared($sql);
            } catch (\Throwable $e) {
                // Hosting without TRIGGER privilege: application-level guards still apply.
                logger()->warning('Ledger trigger skipped: ' . $e->getMessage());
            }
        }
    }
};
