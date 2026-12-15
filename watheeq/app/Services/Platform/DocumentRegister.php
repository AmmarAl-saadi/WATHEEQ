<?php

namespace App\Services\Platform;

/**
 * FR-G1 / FR-G2 / P5 — the deliverable register.
 *
 * §8 asks for thirteen documents; §9 asks for ten signed gates. Both are counted
 * here instead of being asserted in prose, so `docs:verify` and
 * `conformance:score` fail when a document disappears or a gate is unsigned.
 */
class DocumentRegister
{
    public const DOCUMENTS = [
        'architecture' => ['file' => 'docs/handover/01-architecture.md', 'title' => 'System architecture', 'owner' => 'Engineering'],
        'data_dictionary' => ['file' => 'docs/handover/02-data-dictionary.md', 'title' => 'Data dictionary', 'owner' => 'Engineering'],
        'api_reference' => ['file' => 'docs/handover/03-api-reference.md', 'title' => 'API reference', 'owner' => 'Engineering'],
        'posting_manual' => ['file' => 'docs/POSTING-MANUAL.md', 'title' => 'Posting manual', 'owner' => 'Lead accountant'],
        'chart_of_accounts' => ['file' => 'docs/handover/04-chart-of-accounts.md', 'title' => 'Chart of accounts and posting rules', 'owner' => 'Lead accountant'],
        'tax_guide' => ['file' => 'docs/handover/05-tax-configuration.md', 'title' => 'Tax configuration guide', 'owner' => 'Tax advisor'],
        'jofotara_guide' => ['file' => 'docs/handover/06-jofotara-integration.md', 'title' => 'JoFotara integration guide', 'owner' => 'Engineering'],
        'payroll_guide' => ['file' => 'docs/handover/07-payroll-rules.md', 'title' => 'Payroll rules guide', 'owner' => 'HR + accountant'],
        'asset_policies' => ['file' => 'docs/handover/08-asset-policies.md', 'title' => 'Fixed-asset policies', 'owner' => 'Lead accountant'],
        'close_checklist' => ['file' => 'docs/handover/09-period-close.md', 'title' => 'Period close checklist', 'owner' => 'Lead accountant'],
        'recovery_runbook' => ['file' => 'docs/handover/10-backup-recovery.md', 'title' => 'Backup and recovery runbook', 'owner' => 'Operations lead'],
        'security_guide' => ['file' => 'docs/handover/11-security-access.md', 'title' => 'Security and access control', 'owner' => 'Security reviewer'],
        'user_guide' => ['file' => 'docs/handover/12-user-handover.md', 'title' => 'User handover guide', 'owner' => 'Product'],
    ];

    public const GATES = [
        'D1' => 'Chart of accounts and posting rules reviewed',
        'D2' => 'Tax codes, classifications and rates approved',
        'D3' => 'JoFotara / ISTD credentials issued and tested',
        'D4' => 'Sales tax declaration format accepted',
        'D5' => 'Payroll rules and income-tax brackets approved',
        'D6' => 'Fixed-asset useful lives and depreciation approved',
        'D7' => 'Year-end close and retained-earnings treatment approved',
        'D8' => 'Security review completed (RBAC, tenancy, secrets)',
        'D9' => 'Backup and restore drill evidence recorded',
        'D10' => 'Data migration and opening balances reconciled',
    ];

    public function __construct(private readonly string $root)
    {
    }

    public static function make(): self
    {
        return new self(base_path());
    }

    /** @return array<int,string> document keys whose file is absent */
    public function missing(): array
    {
        $missing = [];
        foreach (self::DOCUMENTS as $key => $doc) {
            if (! is_file($this->root . '/' . $doc['file'])) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    public function present(): int
    {
        return count(self::DOCUMENTS) - count($this->missing());
    }

    /** @return array<string,bool> gate id => signed */
    public function gates(): array
    {
        $path = $this->root . '/docs/signoffs/README.md';
        $signed = [];

        foreach (array_keys(self::GATES) as $gate) {
            $signed[$gate] = false;
        }

        if (! is_file($path)) {
            return $signed;
        }

        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            if (! preg_match('/^\|\s*(D\d{1,2})\s*\|/', $line)) {
                continue;
            }
            if (preg_match('/\|\s*SIGNED\s*\|\s*$/i', $line)) {
                $signed[trim(strtok($line, '|'))] = true;
            }
        }

        return $signed;
    }

    public function signedGates(): int
    {
        return count(array_filter($this->gates()));
    }

    /**
     * Requirements marked Verified in the traceability matrix.
     *
     * @return array{verified:int,total:int,rows:array<string,string>}
     */
    public function traceability(): array
    {
        $path = $this->root . '/docs/traceability-matrix.md';
        $rows = [];
        $verified = 0;

        if (is_file($path)) {
            foreach (explode("\n", (string) file_get_contents($path)) as $line) {
                if (! preg_match('/^\|\s*(FR-[A-G]\d)\s*\|/', $line)) {
                    continue;
                }
                $cells = array_map('trim', explode('|', trim($line, '| ')));
                $status = $cells[count($cells) - 1] ?? 'Unknown';
                $rows[$cells[0]] = $status;
                if (strcasecmp($status, 'Verified') === 0) {
                    $verified++;
                }
            }
        }

        // The denominator is the number of identifiers this matrix enumerates,
        // so the arithmetic stays visible even as the PRD's naming evolves.
        return ['verified' => $verified, 'total' => $rows === [] ? 26 : count($rows), 'rows' => $rows];
    }

    /**
     * The PRD's arithmetic: 90 points are code-evidenced across 26 requirements,
     * 10 points are the ten signed gates. A gate is never inferred.
     *
     * @return array{score:float,code_points:float,gate_points:float,verified:int,documents:int,signed_gates:int,missing:array<int,string>}
     */
    public function score(): array
    {
        $trace = $this->traceability();
        $documents = $this->present();
        $signed = $this->signedGates();

        // A requirement only counts when its document set is complete: the
        // evidence rule (§2.2) makes the documents part of the proof.
        $documentFactor = count(self::DOCUMENTS) > 0 ? $documents / count(self::DOCUMENTS) : 0;
        $codePoints = round(90 * ($trace['verified'] / max(1, $trace['total'])) * $documentFactor, 2);
        $gatePoints = round(10 * ($signed / count(self::GATES)), 2);

        return [
            'score' => round($codePoints + $gatePoints, 2),
            'code_points' => $codePoints,
            'gate_points' => $gatePoints,
            'verified' => $trace['verified'],
            'documents' => $documents,
            'signed_gates' => $signed,
            'missing' => $this->missing(),
        ];
    }
}
