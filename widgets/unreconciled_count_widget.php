<?php
/**
 * Widget Name: Unreconciled Items
 * Description: Shows the most recent unreconciled transactions waiting to be reconciled, with a button to open the Reconcile Transactions page.
 * Required Role: bank_accounts_reconcile
 */

if (!defined('CORE_PATH')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

$bankModuleConfig = [];
$bankConfigFile = MODULES_PATH . 'Bank/config.php';
if (is_file($bankConfigFile)) {
    $cfg = include $bankConfigFile;
    if (is_array($cfg)) {
        $bankModuleConfig = $cfg;
    }
}
$bankParent = $bankModuleConfig['bank_account_parent'] ?? '1130';
$unallocatedAccountCode = $bankModuleConfig['unallocated_account_code'] ?? '1300';

$unreconciledCount = 0;
$recent = [];
$bankCodes = [];
try {
    $bankStmt = $pdo->prepare("SELECT code FROM accounts WHERE parent = ?");
    $bankStmt->execute([$bankParent]);
    $bankCodes = $bankStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($bankCodes)) {
        $placeholders = implode(',', array_fill(0, count($bankCodes), '?'));
        $params = array_merge($bankCodes, [$unallocatedAccountCode], $bankCodes, [$unallocatedAccountCode]);
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM transactions
             WHERE is_deleted = 0 AND journal_entry_id = 0
               AND (
                   (debit_account IN ($placeholders) AND credit_account = ?)
                   OR (credit_account IN ($placeholders) AND debit_account = ?)
               )"
        );
        $countStmt->execute($params);
        $unreconciledCount = (int)$countStmt->fetchColumn();

        $listStmt = $pdo->prepare(
            "SELECT id, transaction_date, description, amount, debit_account, credit_account
             FROM transactions
             WHERE is_deleted = 0 AND journal_entry_id = 0
               AND (
                   (debit_account IN ($placeholders) AND credit_account = ?)
                   OR (credit_account IN ($placeholders) AND debit_account = ?)
               )
             ORDER BY transaction_date DESC, id DESC
             LIMIT 5"
        );
        $listStmt->execute($params);
        $recent = $listStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $unreconciledCount = 0;
    $recent = [];
}

$badgeClass = $unreconciledCount > 0 ? 'dash-widget-badge warn' : 'dash-widget-badge';
?>
<span class="<?php echo $badgeClass; ?>" data-widget-badge><?php echo htmlspecialchars((string)$unreconciledCount); ?> waiting</span>
<?php if (empty($recent)): ?>
    <div class="w-empty">No transactions waiting to be reconciled.</div>
<?php else: ?>
    <table class="w-list fixed">
        <colgroup>
            <col style="width: 32%">
            <col style="width: 43%">
            <col style="width: 25%">
        </colgroup>
        <thead>
            <tr>
                <th>Date</th>
                <th>Description</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($recent as $tx):
                $isIn = in_array($tx['debit_account'], $bankCodes, true);
                $signed = $isIn ? (float)$tx['amount'] : -(float)$tx['amount'];
                $amtColor = $isIn ? 'var(--color-success)' : 'var(--color-danger)';
            ?>
            <tr>
                <td class="nowrap"><?php echo htmlspecialchars($tx['transaction_date']); ?></td>
                <td class="ellipsis" title="<?php echo htmlspecialchars($tx['description']); ?>"><?php echo htmlspecialchars($tx['description']); ?></td>
                <td class="num" style="color:<?php echo $amtColor; ?>;"><?php echo ($signed < 0 ? '-' : '+') . number_format(abs($signed), 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($unreconciledCount > count($recent)): ?>
        <div class="w-more">+<?php echo $unreconciledCount - count($recent); ?> more&hellip;</div>
    <?php endif; ?>
<?php endif; ?>
<div class="dash-widget-footer">
    <a href="reconcile_transactions.php" class="button button-sm">Reconcile Transactions</a>
</div>