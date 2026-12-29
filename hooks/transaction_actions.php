<?php
$transaction = $context['transaction'] ?? null;
if (!$transaction) {
    return null;
}

$bankModuleConfig = require(MODULES_PATH . 'Bank/config.php');
$unallocatedAccountCode = $bankModuleConfig['unallocated_account_code'] ?? '1300';

if ($transaction['journal_entry_id'] == 0 && ($transaction['debit_account'] === $unallocatedAccountCode || $transaction['credit_account'] === $unallocatedAccountCode)) {
    echo '<a href="reconcile_transactions.php?transaction_id=' . htmlspecialchars($transaction['id']) . '" class="button" style="background-color: var(--color-warning); color: black;">Reconcile</a>';
    return true;
}

return null;
?>
