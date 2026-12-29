<?php

require_once CORE_PATH . 'accounts.php';
require_once CORE_PATH . 'transactions.php';
require_once CORE_PATH . 'journal_entries.php';
require_once CORE_PATH . 'financial_periods.php';
require_once CORE_PATH . 'vat_rates.php';

function bank_action_config(): array {
    static $cfg = null;
    if (!is_array($cfg)) {
        $f = dirname(__DIR__) . '/config.php';
        $loaded = is_file($f) ? include $f : null;
        $cfg = is_array($loaded) ? $loaded : [];
    }
    return $cfg;
}

function bank_action_descendants(PDO $pdo, string $parentCode): array {
    $out = [];
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE parent = ?");
    $stmt->execute([$parentCode]);
    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($children as $child) {
        $out[] = $child;
        foreach (bank_action_descendants($pdo, (string)$child['code']) as $d) {
            $out[] = $d;
        }
    }
    return $out;
}

function bank_action_definitions(): array {
    $f = __DIR__ . '/bank_actions.php';
    $read  = ['category' => 'read',  'destructive' => false];
    $write = ['category' => 'write', 'destructive' => true];
    $defs = [];

    $defs[] = [
        'name' => 'list_bank_accounts',
        'label' => 'List bank accounts',
        'description' => "List the Bank module's bank accounts — every account in the chart-of-accounts subtree under the configured bank-account parent (default 1130) — with each account's code, name, type, parent code, and current balance. Read-only. Takes no arguments.",
        'inputSchema' => ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_list_bank_accounts'],
        'requiredRole' => ['bank_accounts'],
    ] + $read;

    $defs[] = [
        'name' => 'unreconciled_count',
        'label' => 'Unreconciled transaction count',
        'description' => "Count the Bank module's unreconciled transactions — non-deleted transactions still sitting in the unallocated suspense bucket (journal_entry_id = 0) that straddle a bank account (a child of the bank parent) and the unallocated account (default 1300) — and return the 5 most recent (id, date, description, amount, debit_account, credit_account). Read-only. Takes no arguments.",
        'inputSchema' => ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_unreconciled_count'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $read;

    $defs[] = [
        'name' => 'list_unreconciled_transactions',
        'label' => 'List unreconciled transactions',
        'description' => "List the Bank module's unreconciled transactions (non-deleted lines still in the unallocated suspense bucket, journal_entry_id = 0, straddling a bank account + the unallocated account) with each line's id, date, description, amount, debit_account, credit_account. Unlike unreconciled_count (which returns only the 5 most recent), this returns up to `limit` lines (default 50, max 200) and supports filters: amount (exact match), date_from / date_to (YYYY-MM-DD, inclusive), description (case-insensitive substring). Use this to find the bank line a receipt matches (compare the receipt's amount + date + vendor against these lines), then reconcile_transaction the match. Read-only.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'amount' => ['type' => 'number'],
            'date_from' => ['type' => 'string'],
            'date_to' => ['type' => 'string'],
            'description' => ['type' => 'string'],
            'limit' => ['type' => 'integer'],
        ], 'required' => [], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_list_unreconciled_transactions'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $read;

    $defs[] = [
        'name' => 'reconcile_transaction',
        'label' => 'Reconcile an unreconciled transaction',
        'description' => "Reconcile one unreconciled bank transaction (sitting in the unallocated suspense bucket) by moving it out of the unallocated account into a real account. Creates a new journal entry tagged to the Bank module, posts the replacement transaction line(s), marks the new line(s) with a reconciliation marker, and soft-deletes the original unallocated transaction. If is_vat_applicable is true you MUST pass vat_rate_id, and new_account must be an EXPENSE or REVENUE account — a second VAT line is posted to VAT receivable (expense) or VAT payable (revenue). Reversible via the Un-reconcile Transactions page. transaction_id is the id of the unallocated transaction to reconcile; new_account is the real account code to move it to.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'transaction_id'    => ['type' => 'integer'],
            'new_account'       => ['type' => 'string'],
            'is_vat_applicable' => ['type' => 'boolean'],
            'vat_rate_id'       => ['type' => 'integer'],
        ], 'required' => ['transaction_id', 'new_account'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_reconcile_transaction'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $write;


    $defs[] = [
        'name' => 'add_bank_account',
        'label' => 'Add a bank account',
        'description' => "Add a new bank account to the Bank module — creates a new Asset account under the configured bank-account parent (default 1130) in the chart of accounts. Bank accounts are add+delete only (there is no edit). code is the new account code (must be unique); name is the account name; description is optional. Mirrors the Add Bank Account page.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'code'        => ['type' => 'string'],
            'name'        => ['type' => 'string'],
            'description' => ['type' => 'string'],
        ], 'required' => ['code', 'name'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_add_bank_account'],
        'requiredRole' => ['bank_accounts_add'],
    ] + $write;

    $defs[] = [
        'name' => 'delete_bank_account',
        'label' => 'Delete a bank account',
        'description' => "Delete a bank account from the Bank module. Refused if the account has any associated transactions (the core deleteAccount also requires a zero balance). code is the account code to delete. Mirrors the Manage Bank Accounts page delete.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'code' => ['type' => 'string'],
        ], 'required' => ['code'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_delete_bank_account'],
        'requiredRole' => ['bank_accounts_delete'],
    ] + $write;

    $defs[] = [
        'name' => 'split_transaction',
        'label' => 'Split a transaction into two',
        'description' => "Split one transaction into two: the original is reduced to split_amount (its description gets '_1' appended) and a second transaction is created for the remainder (description gets '_2'), keeping the same accounts, date, period, module and VAT rate. Refused if the transaction's financial period is closed or the two split amounts are not both positive. transaction_id is the id of the transaction to split; split_amount is the amount the ORIGINAL transaction should become (the remainder becomes the second transaction). Mirrors the Reconcile Transactions page split.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'transaction_id' => ['type' => 'integer'],
            'split_amount'   => ['type' => 'number'],
        ], 'required' => ['transaction_id', 'split_amount'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_split_transaction'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $write;

    $defs[] = [
        'name' => 'delete_unreconciled_transaction',
        'label' => 'Delete an unreconciled transaction',
        'description' => "Delete a single transaction outright (soft-delete). Used on the Reconcile Transactions page to remove an unreconciled bank transaction that should not have been imported. Refused if the transaction's financial period is closed or its date is in a closed VAT period (the core deleteTransaction guard). transaction_id is the id of the transaction to delete. Mirrors the Reconcile Transactions page delete.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'transaction_id' => ['type' => 'integer'],
        ], 'required' => ['transaction_id'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_delete_unreconciled_transaction'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $write;

    $defs[] = [
        'name' => 'unreconcile_journal',
        'label' => 'Un-reconcile a journal entry',
        'description' => "Reverse a reconciliation: soft-delete all the transactions in a journal entry, delete the journal entry, and create a new unallocated transaction (a single line, or the net + VAT lines combined into one) that returns the amount to the unallocated suspense bucket — the opposite of reconcile_transaction. Supports journal entries with 1 or 2 transactions (a net line, or a net + VAT line). journal_entry_id is the id of the reconciled journal entry to un-reconcile. Mirrors the Un-reconcile Transactions page (which parses the '{txId}_{bankCode}_{bankSide}' reconciliation marker to find the bank side).",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'journal_entry_id' => ['type' => 'integer'],
        ], 'required' => ['journal_entry_id'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_unreconcile_journal'],
        'requiredRole' => ['bank_accounts_reconcile'],
    ] + $write;

    $defs[] = [
        'name' => 'generate_bank_statement',
        'label' => 'Generate a bank statement',
        'description' => "Generate a bank statement for one bank account over a date range — the list of transactions involving that bank account (date, description, amount in, amount out, running balance) plus total in, total out and net change, rendered as an inline table in the tool card. Read-only. bank_account is the bank account code; EITHER financial_period_id (uses that period's start/end) OR both start_date and end_date (YYYY-MM-DD) must be given. Mirrors the Bank Report page's on-screen statement (for the downloadable PDF, open bankreport.php).",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'bank_account'        => ['type' => 'string'],
            'financial_period_id' => ['type' => 'integer'],
            'start_date'          => ['type' => 'string'],
            'end_date'            => ['type' => 'string'],
        ], 'required' => ['bank_account'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_generate_bank_statement'],
        'requiredRole' => ['bank_accounts_statement'],
    ] + $read;

    $defs[] = [
        'name' => 'import_bank_statement',
        'label' => 'Import a bank statement',
        'description' => "Import a bank statement into the Bank module's unreconciled queue. Each line becomes an unallocated suspense transaction (journal_entry_id = 0) between the bank account and the unallocated account — exactly what the manual OFX import creates — ready to reconcile. Use this when the user provides a statement from ANY source (a PDF/CSV/OFX of another bank or accounting system, a screenshot, or typed lines): read the statement (document input / vision) and pass the extracted lines here. bank_account is the bank account code (see list_bank_accounts). transactions is the list of lines, each with date (YYYY-MM-DD), description, and amount — SIGNED, the OFX convention: negative = money OUT of the account (a debit), positive = money IN (a credit). source is an optional free-text label for the audit trail (e.g. 'FNB statement July 2026 (PDF)'). Lines whose date has no financial period, or whose period is closed, are skipped and reported (not fatal). AI-only: there is no user-facing page for this action.",
        'inputSchema' => ['type' => 'object', 'properties' => [
            'bank_account' => ['type' => 'string'],
            'source' => ['type' => 'string'],
            'transactions' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'object', 'properties' => [
                'date' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'amount' => ['type' => 'number'],
            ], 'required' => ['date', 'description', 'amount'], 'additionalProperties' => false]],
        ], 'required' => ['bank_account', 'transactions'], 'additionalProperties' => false],
        'handler' => ['file' => $f, 'function' => 'bank_action_import_bank_statement'],
        'requiredRole' => ['bank_accounts_import'],
    ] + $write;

    return $defs;
}


function bank_action_list_bank_accounts(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent = $cfg['bank_account_parent'] ?? '1130';
    $accounts = bank_action_descendants($pdo, $parent);
    $out = [];
    foreach ($accounts as $a) {
        $out[] = [
            'code'         => $a['code'],
            'name'         => $a['name'],
            'account_type' => $a['account_type'],
            'parent'       => $a['parent'],
            'balance'      => calculateAccountBalance($pdo, (string)$a['code']),
        ];
    }
    return ['ok' => true, 'result' => $out, 'message' => count($out) . ' bank account(s)'];
}

function bank_action_unreconciled_count(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent     = $cfg['bank_account_parent'] ?? '1130';
    $unallocated = $cfg['unallocated_account_code'] ?? '1300';

    $bankStmt = $pdo->prepare("SELECT code FROM accounts WHERE parent = ?");
    $bankStmt->execute([$parent]);
    $bankCodes = $bankStmt->fetchAll(PDO::FETCH_COLUMN);

    $count = 0;
    $recent = [];
    if (!empty($bankCodes)) {
        $ph = implode(',', array_fill(0, count($bankCodes), '?'));
        $params = array_merge($bankCodes, [$unallocated], $bankCodes, [$unallocated]);
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM transactions
             WHERE is_deleted = 0 AND journal_entry_id = 0
               AND (
                   (debit_account IN ($ph) AND credit_account = ?)
                   OR (credit_account IN ($ph) AND debit_account = ?)
               )"
        );
        $countStmt->execute($params);
        $count = (int)$countStmt->fetchColumn();

        $listStmt = $pdo->prepare(
            "SELECT id, transaction_date, description, amount, debit_account, credit_account
             FROM transactions
             WHERE is_deleted = 0 AND journal_entry_id = 0
               AND (
                   (debit_account IN ($ph) AND credit_account = ?)
                   OR (credit_account IN ($ph) AND debit_account = ?)
               )
             ORDER BY transaction_date DESC, id DESC
             LIMIT 5"
        );
        $listStmt->execute($params);
        $recent = $listStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return ['ok' => true, 'result' => ['count' => $count, 'recent' => $recent], 'message' => $count . ' unreconciled transaction(s)'];
}

function bank_action_list_unreconciled_transactions(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent     = $cfg['bank_account_parent'] ?? '1130';
    $unallocated = $cfg['unallocated_account_code'] ?? '1300';

    $limit = isset($args['limit']) ? (int)$args['limit'] : 50;
    $limit = max(1, min(200, $limit));

    $bankStmt = $pdo->prepare("SELECT code FROM accounts WHERE parent = ?");
    $bankStmt->execute([$parent]);
    $bankCodes = $bankStmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($bankCodes)) {
        return ['ok' => true, 'result' => ['count' => 0, 'transactions' => []], 'message' => 'No bank accounts are configured (none under parent ' . $parent . '), so there are no unreconciled transactions.'];
    }

    $ph = implode(',', array_fill(0, count($bankCodes), '?'));
    $where = "is_deleted = 0 AND journal_entry_id = 0 AND (
                (debit_account IN ($ph) AND credit_account = ?)
                OR (credit_account IN ($ph) AND debit_account = ?)
              )";
    $params = array_merge($bankCodes, [$unallocated], $bankCodes, [$unallocated]);

    if (isset($args['amount']) && $args['amount'] !== '' && $args['amount'] !== null) {
        $where .= " AND amount = ?";
        $params[] = (float)$args['amount'];
    }
    if (isset($args['date_from']) && trim((string)$args['date_from']) !== '') {
        $where .= " AND date(transaction_date) >= date(?)";
        $params[] = trim((string)$args['date_from']);
    }
    if (isset($args['date_to']) && trim((string)$args['date_to']) !== '') {
        $where .= " AND date(transaction_date) <= date(?)";
        $params[] = trim((string)$args['date_to']);
    }
    if (isset($args['description']) && trim((string)$args['description']) !== '') {
        $where .= " AND LOWER(description) LIKE ?";
        $params[] = '%' . strtolower(trim((string)$args['description'])) . '%';
    }

    $stmt = $pdo->prepare(
        "SELECT id, transaction_date, description, amount, debit_account, credit_account
         FROM transactions
         WHERE $where
         ORDER BY transaction_date DESC, id DESC
         LIMIT " . $limit
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['amount'] = (float)$r['amount'];
    }
    unset($r);
    return ['ok' => true, 'result' => ['count' => count($rows), 'transactions' => $rows], 'message' => count($rows) . ' unreconciled transaction(s)'];
}

function bank_action_reconcile_transaction(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $unallocatedAccountCode = $cfg['unallocated_account_code'] ?? '1300';

    $transactionId   = (int)$args['transaction_id'];
    $newAccountCode  = trim((string)$args['new_account']);
    $isVatApplicable = !empty($args['is_vat_applicable']);
    $vatRateId       = isset($args['vat_rate_id']) ? (int)$args['vat_rate_id'] : 0;

    $transaction = getTransaction($pdo, $transactionId);
    if (!$transaction) {
        return ['ok' => false, 'message' => 'Transaction not found.'];
    }

    if ($transaction['debit_account'] === $unallocatedAccountCode) {
        $originalDebit  = $unallocatedAccountCode;
        $originalCredit = $transaction['credit_account'];
    } elseif ($transaction['credit_account'] === $unallocatedAccountCode) {
        $originalDebit  = $transaction['debit_account'];
        $originalCredit = $unallocatedAccountCode;
    } else {
        return ['ok' => false, 'message' => "Transaction is not allocated to the Unallocated Account ($unallocatedAccountCode)."];
    }

    $transactionDate = $transaction['transaction_date'];
    $periodId        = getFinancialPeriodIdByDate($pdo, $transactionDate);
    if (!$periodId) {
        return ['ok' => false, 'message' => "No financial period found for date $transactionDate."];
    }

    $description    = $transaction['description'] ?? 'Reconciled';
    $journalEntryId = createJournalEntry($pdo, $description, $transactionDate, $periodId, $userId);
    if (!$journalEntryId) {
        return ['ok' => false, 'message' => 'Failed to create journal entry.'];
    }

    $originalModuleId = $transaction['module_id'] ?? 0;
    if ($originalModuleId > 0) {
        $updateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
        $updateJE->execute([$originalModuleId, $journalEntryId]);
    }

    $bankAccountCode = ($originalDebit === $unallocatedAccountCode) ? $originalCredit : $originalDebit;
    $gross = (float)$transaction['amount'];

    $bankFolder = basename(dirname(__DIR__));
    $modStmt = $pdo->prepare("SELECT id FROM modules WHERE path = ?");
    $modStmt->execute([$bankFolder]);
    $bankModuleId = (int)($modStmt->fetchColumn() ?: 0);

    if (!$isVatApplicable) {
        $debitAcc  = ($originalDebit === $unallocatedAccountCode) ? $newAccountCode : $bankAccountCode;
        $creditAcc = ($originalDebit === $unallocatedAccountCode) ? $bankAccountCode : $newAccountCode;

        $res = createTransaction(
            $pdo, $journalEntryId, $debitAcc, $creditAcc, $gross,
            $description, $transactionDate, $periodId, $userId,
            $bankModuleId,
            0
        );
        if (!$res) {
            return ['ok' => false, 'message' => "Failed to reconcile transaction (non-VAT). Partial state: journal entry $journalEntryId was created."];
        }
        $bankSide  = ($creditAcc === $bankAccountCode) ? 'credit' : 'debit';
        $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";
        $stmtMeta = $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?");
        $stmtMeta->execute([$metaValue, $res]);

        deleteTransaction($pdo, $transactionId, $userId);
        return ['ok' => true, 'result' => ['journal_entry_id' => $journalEntryId, 'transaction_id' => $res, 'meta' => $metaValue], 'message' => 'Transaction reconciled without VAT.'];
    }

    if ($vatRateId <= 0) {
        return ['ok' => false, 'message' => "Please select a valid VAT Rate. Partial state: journal entry $journalEntryId was created."];
    }
    $vatRateInfo = getVATRate($pdo, $vatRateId);
    if (!$vatRateInfo) {
        return ['ok' => false, 'message' => "Invalid VAT Rate selected. Partial state: journal entry $journalEntryId was created."];
    }
    $vatRateValue = (float)$vatRateInfo['rate_value'];

    $net = $gross / (1 + ($vatRateValue / 100.0));
    $vat = $gross - $net;

    $vatPeriodStmt = $pdo->prepare("SELECT * FROM vat_periods WHERE start_date <= ? AND end_date >= ? AND status = 'open' LIMIT 1");
    $vatPeriodStmt->execute([$transactionDate, $transactionDate]);
    $vatPeriod = $vatPeriodStmt->fetch(PDO::FETCH_ASSOC);
    if (!$vatPeriod) {
        return ['ok' => false, 'message' => "No open VAT period found for transaction date $transactionDate. Partial state: journal entry $journalEntryId was created."];
    }

    $newAccData = getAccount($pdo, $newAccountCode);
    if (!$newAccData) {
        return ['ok' => false, 'message' => "Account $newAccountCode not found. Partial state: journal entry $journalEntryId was created."];
    }
    $accountType = strtolower($newAccData['account_type'] ?? '');

    $tidTotal = 0;
    if ($originalDebit === $unallocatedAccountCode) {
        $tidTotal = createTransaction(
            $pdo, $journalEntryId, $newAccountCode, $bankAccountCode, $gross,
            $description, $transactionDate, $periodId, $userId, $bankModuleId, $vatRateId
        );
        if ($tidTotal) {
            $bankSide  = ($bankAccountCode === $bankAccountCode) ? 'credit' : 'debit';
            $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";
            $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")->execute([$metaValue, $tidTotal]);
        }
    } else {
        $tidTotal = createTransaction(
            $pdo, $journalEntryId, $bankAccountCode, $newAccountCode, $gross,
            $description, $transactionDate, $periodId, $userId, $bankModuleId, $vatRateId
        );
        if ($tidTotal) {
            $bankSide  = ($bankAccountCode === $bankAccountCode) ? 'debit' : 'credit';
            $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";
            $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")->execute([$metaValue, $tidTotal]);
        }
    }
    if (!$tidTotal) {
        return ['ok' => false, 'message' => "Failed to insert the total line (VAT). Partial state: journal entry $journalEntryId was created."];
    }

    $tidVat = 0;
    if ($accountType === 'expense') {
        $tidVat = createTransaction(
            $pdo, $journalEntryId, VAT_RECEIVABLE_ACC_CODE, $newAccountCode, $vat,
            $description . ' (VAT)', $transactionDate, $periodId, $userId, $bankModuleId, $vatRateId
        );
        if ($tidVat) {
            $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")->execute(["{$transactionId}_{$bankAccountCode}_vat", $tidVat]);
        }
    } elseif (in_array($accountType, ['revenue', 'income'], true)) {
        $tidVat = createTransaction(
            $pdo, $journalEntryId, $newAccountCode, VAT_PAYABLE_ACC_CODE, $vat,
            $description . ' (VAT)', $transactionDate, $periodId, $userId, $bankModuleId, $vatRateId
        );
        if ($tidVat) {
            $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")->execute(["{$transactionId}_{$bankAccountCode}_vat", $tidVat]);
        }
    } else {
        return ['ok' => false, 'message' => "Secondary account is not expense or revenue; cannot allocate VAT. Partial state: journal entry $journalEntryId + gross line $tidTotal were created."];
    }
    if (!$tidVat) {
        return ['ok' => false, 'message' => "Failed to insert the VAT portion. Partial state: journal entry $journalEntryId + gross line $tidTotal were created."];
    }

    deleteTransaction($pdo, $transactionId, $userId);
    return ['ok' => true, 'result' => ['journal_entry_id' => $journalEntryId, 'gross_transaction_id' => $tidTotal, 'vat_transaction_id' => $tidVat], 'message' => 'Transaction reconciled with VAT in a new journal entry.'];
}


function bank_action_add_bank_account(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent = $cfg['bank_account_parent'] ?? '1130';

    $code        = trim((string)($args['code'] ?? ''));
    $name        = trim((string)($args['name'] ?? ''));
    $description = trim((string)($args['description'] ?? ''));

    if ($code === '' || $name === '') {
        return ['ok' => false, 'message' => 'Code and Name are required.'];
    }
    if (getAccount($pdo, $code)) {
        return ['ok' => false, 'message' => "An account with code [$code] already exists."];
    }
    $result = createAccount($pdo, $code, $name, 'Asset', $userId, $description, $parent, false);
    if (!$result) {
        return ['ok' => false, 'message' => 'Failed to create bank account. Please try again.'];
    }
    return ['ok' => true, 'result' => ['code' => $code, 'name' => $name, 'parent' => $parent], 'message' => "Bank account [$code] $name has been successfully added!"];
}

function bank_action_delete_bank_account(PDO $pdo, array $args, int $userId): array {
    $code = trim((string)($args['code'] ?? ''));
    if ($code === '') {
        return ['ok' => false, 'message' => 'A bank account code is required.'];
    }
    $account = getAccount($pdo, $code);
    if (!$account) {
        return ['ok' => false, 'message' => 'Bank account not found.'];
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE (debit_account = ? OR credit_account = ?) AND is_deleted = 0");
    $stmt->execute([$code, $code]);
    if ((int)$stmt->fetchColumn() > 0) {
        return ['ok' => false, 'message' => "Cannot delete bank account [$code] {$account['name']} because it has associated transactions."];
    }
    $deleted = deleteAccount($pdo, $code, $userId);
    if (!$deleted) {
        return ['ok' => false, 'message' => "Failed to delete bank account [$code] (it may have a non-zero balance, or a module blocked the deletion). Please try again."];
    }
    return ['ok' => true, 'result' => ['code' => $code], 'message' => "Bank account [$code] has been successfully deleted."];
}

function bank_action_split_transaction(PDO $pdo, array $args, int $userId): array {
    $transactionId = (int)($args['transaction_id'] ?? 0);
    $amount1       = (float)($args['split_amount'] ?? 0);

    $transaction = getTransaction($pdo, $transactionId);
    if (!$transaction) {
        return ['ok' => false, 'message' => 'Transaction not found.'];
    }
    if (!canPostToPeriod($pdo, (int)$transaction['period_id'])) {
        return ['ok' => false, 'message' => 'Cannot split transaction: financial period is closed.'];
    }

    $originalAmount = (float)$transaction['amount'];
    $amount2       = $originalAmount - $amount1;
    if ($amount1 <= 0 || $amount2 <= 0) {
        return ['ok' => false, 'message' => 'Invalid split amounts.'];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE transactions SET amount = :amt, description = description || '_1' WHERE id = :id");
        $stmt->execute([':amt' => $amount1, ':id' => $transactionId]);

        $stmt = $pdo->prepare("
            INSERT INTO transactions (
                journal_entry_id, debit_account, credit_account, amount, description,
                transaction_date, period_id, created_by, is_deleted, module_id, vat_rates_id
            ) VALUES (
                :journal_entry_id, :debit_account, :credit_account, :amount, :description,
                :transaction_date, :period_id, :created_by, 0, :module_id, :vat_rates_id
            )
        ");
        $stmt->execute([
            ':journal_entry_id' => $transaction['journal_entry_id'],
            ':debit_account'    => $transaction['debit_account'],
            ':credit_account'   => $transaction['credit_account'],
            ':amount'           => $amount2,
            ':description'      => ($transaction['description'] ?? '') . '_2',
            ':transaction_date' => $transaction['transaction_date'],
            ':period_id'        => $transaction['period_id'],
            ':created_by'       => $userId,
            ':module_id'        => $transaction['module_id'] ?? 0,
            ':vat_rates_id'     => $transaction['vat_rates_id'] ?? 0,
        ]);
        $newTxId = (int)$pdo->lastInsertId();

        $pdo->commit();
        return ['ok' => true, 'result' => ['original_transaction_id' => $transactionId, 'new_transaction_id' => $newTxId, 'amount1' => $amount1, 'amount2' => $amount2], 'message' => 'Transaction has been successfully split.'];
    } catch (Exception $e) {
        $pdo->rollBack();
        return ['ok' => false, 'message' => 'Error splitting transaction: ' . $e->getMessage()];
    }
}

function bank_action_delete_unreconciled_transaction(PDO $pdo, array $args, int $userId): array {
    $transactionId = (int)($args['transaction_id'] ?? 0);
    $transaction = getTransaction($pdo, $transactionId);
    if (!$transaction) {
        return ['ok' => false, 'message' => 'Transaction not found.'];
    }
    try {
        $deleted = deleteTransaction($pdo, $transactionId, $userId);
    } catch (Exception $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
    if (!$deleted) {
        return ['ok' => false, 'message' => 'Failed to delete transaction.'];
    }
    return ['ok' => true, 'result' => ['transaction_id' => $transactionId], 'message' => 'Transaction has been deleted.'];
}

function bank_action_unreconcile_journal(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $unallocatedAccountCode = $cfg['unallocated_account_code'] ?? '1300';

    $journalEntryId = (int)($args['journal_entry_id'] ?? 0);
    if ($journalEntryId <= 0) {
        return ['ok' => false, 'message' => 'Invalid or missing journal entry ID.'];
    }

    $journalEntry = getJournalEntry($pdo, $journalEntryId);
    if (!$journalEntry) {
        return ['ok' => false, 'message' => "Journal Entry #{$journalEntryId} not found."];
    }

    $stmt = $pdo->prepare("SELECT * FROM transactions WHERE journal_entry_id = :jeId AND is_deleted = 0");
    $stmt->execute([':jeId' => $journalEntryId]);
    $oldTxList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$oldTxList) {
        return ['ok' => false, 'message' => "No transactions found for Journal Entry #{$journalEntryId}."];
    }
    if (count($oldTxList) > 2) {
        return ['ok' => false, 'message' => "This un-reconcile logic supports up to 2 transactions. Found " . count($oldTxList) . "."];
    }

    $newTxId = 0;
    try {
        $pdo->beginTransaction();

        $stmtDel = $pdo->prepare("UPDATE transactions SET is_deleted = 1 WHERE journal_entry_id = :jeId");
        $stmtDel->execute([':jeId' => $journalEntryId]);

        if (!deleteJournalEntry($pdo, $journalEntryId, $userId)) {
            throw new Exception("Failed to delete the journal entry (it may be in a closed financial period or closed VAT period, or be a system-generated entry).");
        }

        $countTx         = count($oldTxList);
        $transactionDate = $journalEntry['date'];
        $periodId        = $journalEntry['financial_period_id'];

        if ($countTx === 1) {
            $oldTx      = $oldTxList[0];
            $debitAcc   = $oldTx['debit_account'];
            $creditAcc  = $oldTx['credit_account'];
            $amount     = (float)$oldTx['amount'];
            $oldDesc    = $oldTx['description'];

            if ($debitAcc !== $unallocatedAccountCode) {
                $newDebit  = $unallocatedAccountCode;
                $newCredit = $creditAcc;
            } else {
                $newDebit  = $debitAcc;
                $newCredit = $unallocatedAccountCode;
            }

            $newTxId = createTransaction($pdo, 0, $newDebit, $newCredit, $amount, $oldDesc, $oldTx['transaction_date'], $periodId, $userId);
            if ($newTxId) {
                $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")->execute([$newTxId]);
            } else {
                throw new Exception("Failed to create unallocated transaction in single-transaction scenario.");
            }
        }
        elseif ($countTx === 2) {
            $txA = $oldTxList[0];
            $txB = $oldTxList[1];

            $metaA = explode('_', (string)$txA['meta']);
            $metaB = explode('_', (string)$txB['meta']);
            $bankSideA = isset($metaA[2]) ? strtolower($metaA[2]) : null;
            $bankSideB = isset($metaB[2]) ? strtolower($metaB[2]) : null;

            $nonVatLines = [];
            if ($bankSideA !== 'vat') {
                $nonVatLines[] = $txA;
            }
            if ($bankSideB !== 'vat') {
                $nonVatLines[] = $txB;
            }

            $countNonVat  = count($nonVatLines);
            $combinedDesc = $journalEntry['description'] ? $journalEntry['description'] : 'Unreconciled';

            if ($countNonVat === 0) {
            } elseif ($countNonVat === 1) {
                $netTx        = $nonVatLines[0];
                $netMeta      = explode('_', (string)$netTx['meta']);
                $netBankCode  = isset($netMeta[1]) ? $netMeta[1] : null;
                $netBankSide  = isset($netMeta[2]) ? strtolower($netMeta[2]) : null;

                if ($netBankSide === 'credit') {
                    $newDebit  = $unallocatedAccountCode;
                    $newCredit = $netBankCode;
                } else {
                    $newDebit  = $netBankCode;
                    $newCredit = $unallocatedAccountCode;
                }

                $amount  = (float)$netTx['amount'];
                $newTxId = createTransaction($pdo, 0, $newDebit, $newCredit, $amount, $combinedDesc, $transactionDate, $periodId, $userId);
                if ($newTxId) {
                    $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")->execute([$newTxId]);
                } else {
                    throw new Exception("Failed to create unallocated transaction from net line only.");
                }
            } else {
                $amt1 = (float)$nonVatLines[0]['amount'];
                $amt2 = (float)$nonVatLines[1]['amount'];
                $total = $amt1 + $amt2;

                $netMeta      = explode('_', (string)$nonVatLines[0]['meta']);
                $netBankCode  = isset($netMeta[1]) ? $netMeta[1] : null;
                $netBankSide  = isset($netMeta[2]) ? strtolower($netMeta[2]) : null;

                if ($netBankSide === 'credit') {
                    $newDebit  = $unallocatedAccountCode;
                    $newCredit = $netBankCode;
                } else {
                    $newDebit  = $netBankCode;
                    $newCredit = $unallocatedAccountCode;
                }

                $newTxId = createTransaction($pdo, 0, $newDebit, $newCredit, $total, $combinedDesc, $transactionDate, $periodId, $userId);
                if ($newTxId) {
                    $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")->execute([$newTxId]);
                } else {
                    throw new Exception("Failed to create unallocated transaction from combined net lines.");
                }
            }
        }

        $pdo->commit();
        return ['ok' => true, 'result' => ['journal_entry_id' => $journalEntryId, 'new_transaction_id' => $newTxId], 'message' => "Journal Entry #{$journalEntryId} has been successfully un-reconciled!"];
    } catch (Exception $e) {
        $pdo->rollBack();
        return ['ok' => false, 'message' => "Un-reconcile error: " . $e->getMessage()];
    }
}

function bank_action_generate_bank_statement(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent = $cfg['bank_account_parent'] ?? '1130';

    $bankAccount = trim((string)($args['bank_account'] ?? ''));
    if ($bankAccount === '') {
        return ['ok' => false, 'message' => 'A bank account is required.'];
    }

    $accountCheck = getAccount($pdo, $bankAccount);
    if (!$accountCheck) {
        return ['ok' => false, 'message' => "Bank Account [$bankAccount] not found."];
    }
    $bankCodes = array_column(bank_action_descendants($pdo, $parent), 'code');
    if (!in_array($bankAccount, $bankCodes, true)) {
        return ['ok' => false, 'message' => "Account [$bankAccount] is not a bank account (not under the bank parent $parent)."];
    }

    $startDate = '';
    $endDate   = '';
    if (!empty($args['financial_period_id'])) {
        $periodData = getFinancialPeriod($pdo, (int)$args['financial_period_id']);
        if (!$periodData) {
            return ['ok' => false, 'message' => 'Selected financial period not found.'];
        }
        $startDate = $periodData['start_date'];
        $endDate   = $periodData['end_date'];
    } else {
        $startDate = trim((string)($args['start_date'] ?? ''));
        $endDate   = trim((string)($args['end_date'] ?? ''));
        if ($startDate === '' || $endDate === '') {
            return ['ok' => false, 'message' => 'Please provide both start_date and end_date (YYYY-MM-DD) or a financial_period_id.'];
        }
        if ($startDate > $endDate) {
            return ['ok' => false, 'message' => 'Start date cannot be after end date.'];
        }
    }

    $sql = "
        SELECT t.id, t.transaction_date, t.debit_account, t.credit_account, t.amount, t.description,
               d.name AS debit_name, c.name AS credit_name
        FROM transactions t
        LEFT JOIN accounts d ON t.debit_account = d.code
        LEFT JOIN accounts c ON t.credit_account = c.code
        WHERE t.is_deleted = 0
          AND (t.debit_account = :bank OR t.credit_account = :bank)
          AND t.transaction_date BETWEEN :start AND :end
        ORDER BY t.transaction_date ASC, t.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':bank' => $bankAccount, ':start' => $startDate, ':end' => $endDate]);
    $bankTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalDebit  = 0.0;
    $totalCredit = 0.0;
    $rows   = [];
    $running = 0.0;
    foreach ($bankTransactions as $tx) {
        $isIn   = ($tx['debit_account'] === $bankAccount);
        $amount = (float)$tx['amount'];
        if ($isIn) {
            $totalDebit += $amount;
            $running   += $amount;
        } else {
            $totalCredit += $amount;
            $running     -= $amount;
        }
        $rows[] = [
            'id'          => (int)$tx['id'],
            'date'        => (string)$tx['transaction_date'],
            'description' => (string)$tx['description'],
            'in'          => $isIn ? $amount : 0.0,
            'out'         => $isIn ? 0.0 : $amount,
            'balance'     => $running,
        ];
    }
    $netBalanceChange = $totalDebit - $totalCredit;

    $md  = "| Date | Description | In | Out | Balance |\n";
    $md .= "|------|-------------|----|----|---------|\n";
    foreach ($rows as $r) {
        $md .= "| " . $r['date'] . " | " . str_replace('|', '\\|', (string)$r['description']) . " | "
            . ($r['in'] > 0 ? number_format($r['in'], 2) : '') . " | "
            . ($r['out'] > 0 ? number_format($r['out'], 2) : '') . " | "
            . number_format($r['balance'], 2) . " |\n";
    }
    $md .= "\n**Total in:** " . number_format($totalDebit, 2) . " · **Total out:** " . number_format($totalCredit, 2) . " · **Net:** " . number_format($netBalanceChange, 2);

    $accountName = (string)$accountCheck['name'];
    return [
        'ok'      => true,
        'result'  => $rows,
        'preview' => $md,
        'message' => "Bank statement for $bankAccount $accountName, $startDate to $endDate: " . count($rows) . " row(s), in " . number_format($totalDebit, 2) . ", out " . number_format($totalCredit, 2) . ", net " . number_format($netBalanceChange, 2) . ".",
    ];
}

function bank_action_import_bank_statement(PDO $pdo, array $args, int $userId): array {
    $cfg = bank_action_config();
    $parent      = $cfg['bank_account_parent'] ?? '1130';
    $unallocated = $cfg['unallocated_account_code'] ?? '1300';

    $bankAccount = trim((string)($args['bank_account'] ?? ''));
    $source      = trim((string)($args['source'] ?? ''));
    $rows        = $args['transactions'] ?? [];
    if (!is_array($rows) || count($rows) === 0) {
        return ['ok' => false, 'message' => 'No transactions provided.'];
    }

    $account = getAccount($pdo, $bankAccount);
    if (!$account) {
        return ['ok' => false, 'message' => "Bank Account [$bankAccount] not found."];
    }
    $bankCodes = array_column(bank_action_descendants($pdo, $parent), 'code');
    if (!in_array($bankAccount, $bankCodes, true)) {
        return ['ok' => false, 'message' => "Account [$bankAccount] is not a bank account (not under the bank parent $parent)."];
    }
    $unallocatedAccount = getAccount($pdo, $unallocated);
    if (!$unallocatedAccount) {
        return ['ok' => false, 'message' => "Unallocated Account [$unallocated] not found."];
    }

    $bankFolder = basename(dirname(__DIR__));
    $modStmt = $pdo->prepare("SELECT id FROM modules WHERE path = ?");
    $modStmt->execute([$bankFolder]);
    $bankModuleId = (int)($modStmt->fetchColumn() ?: 0);

    $imported = 0;
    $totalIn  = 0.0;
    $totalOut = 0.0;
    $importedRows = [];
    $skipped = [];

    foreach ($rows as $i => $row) {
        $label       = 'Line ' . ($i + 1);
        $date        = trim((string)($row['date'] ?? ''));
        $description = trim((string)($row['description'] ?? ''));
        $amount      = (float)($row['amount'] ?? 0);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            $skipped[] = ['line' => $label, 'date' => $date, 'description' => $description, 'amount' => $amount, 'reason' => 'Invalid date (expected YYYY-MM-DD).'];
            continue;
        }
        if ($amount == 0.0) {
            $skipped[] = ['line' => $label, 'date' => $date, 'description' => $description, 'amount' => $amount, 'reason' => 'Amount is zero.'];
            continue;
        }
        $periodId = getFinancialPeriodIdByDate($pdo, $date);
        if (!$periodId) {
            $skipped[] = ['line' => $label, 'date' => $date, 'description' => $description, 'amount' => $amount, 'reason' => "No financial period found for date $date."];
            continue;
        }
        if (!canPostToPeriod($pdo, $periodId)) {
            $skipped[] = ['line' => $label, 'date' => $date, 'description' => $description, 'amount' => $amount, 'reason' => "Financial period for $date is closed."];
            continue;
        }

        $isDebit       = ($amount < 0);
        $absAmount     = abs($amount);
        $debitAccount  = $isDebit ? $unallocated : $bankAccount;
        $creditAccount = $isDebit ? $bankAccount : $unallocated;

        $txDescription = ($description !== '') ? $description : 'Bank Transaction';
        $transactionId = createTransaction(
            $pdo, 0, $debitAccount, $creditAccount, $absAmount,
            $txDescription, $date, $periodId, $userId, $bankModuleId
        );
        if ($transactionId) {
            $imported++;
            if ($isDebit) { $totalOut += $absAmount; } else { $totalIn += $absAmount; }
            $importedRows[] = [
                'id'          => (int)$transactionId,
                'date'        => $date,
                'description' => $txDescription,
                'in'          => $isDebit ? 0.0 : $absAmount,
                'out'         => $isDebit ? $absAmount : 0.0,
            ];
        } else {
            $realReason = $_SESSION['transaction_error'] ?? 'Failed to create transaction.';
            unset($_SESSION['transaction_error']);
            $skipped[] = ['line' => $label, 'date' => $date, 'description' => $description, 'amount' => $amount, 'reason' => $realReason];
        }
    }

    if ($imported === 0) {
        return [
            'ok'      => false,
            'result'  => ['imported' => 0, 'skipped' => count($skipped), 'skipped_details' => $skipped],
            'message' => 'No transactions were imported — all ' . count($skipped) . ' line(s) were skipped (see skipped_details).',
        ];
    }

    $md  = "| Date | Description | In | Out |\n";
    $md .= "|------|-------------|----|----|\n";
    foreach ($importedRows as $r) {
        $md .= "| " . $r['date'] . " | " . str_replace('|', '\\|', (string)$r['description']) . " | "
            . ($r['in'] > 0 ? number_format($r['in'], 2) : '') . " | "
            . ($r['out'] > 0 ? number_format($r['out'], 2) : '') . " |\n";
    }
    $md .= "\n**Total in:** " . number_format($totalIn, 2) . " · **Total out:** " . number_format($totalOut, 2) . " · **Net:** " . number_format($totalIn - $totalOut, 2);
    if (count($skipped) > 0) {
        $md .= "\n\n**Skipped (" . count($skipped) . "):**\n";
        foreach ($skipped as $s) {
            $md .= "- " . $s['line'] . ' (' . $s['date'] . ', ' . number_format($s['amount'], 2) . '): ' . $s['reason'] . "\n";
        }
    }

    $accountName = (string)$account['name'];
    $msg = "Imported $imported transaction(s) into bank account $bankAccount $accountName"
        . ($source !== '' ? " from $source" : '')
        . " (in " . number_format($totalIn, 2) . ", out " . number_format($totalOut, 2) . ")."
        . (count($skipped) > 0 ? ' ' . count($skipped) . ' line(s) skipped.' : '');

    return [
        'ok'      => true,
        'result'  => $importedRows,
        'preview' => $md,
        'message' => $msg,
        'skipped' => $skipped,
    ];
}