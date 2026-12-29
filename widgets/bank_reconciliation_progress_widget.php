<?php
/**
 * Widget Name: Bank Reconciliation Progress
 * Description: How many bank lines are reconciled vs still waiting, with a progress bar.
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

$reconciled = 0;
$waiting = 0;
try {
    $bankStmt = $pdo->prepare("SELECT code FROM accounts WHERE parent = ?");
    $bankStmt->execute([$bankParent]);
    $bankCodes = $bankStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($bankCodes)) {
        $placeholders = implode(',', array_fill(0, count($bankCodes), '?'));
        $params = array_merge($bankCodes, [$unallocatedAccountCode], $bankCodes, [$unallocatedAccountCode]);
        $stmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN journal_entry_id = 0 THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN journal_entry_id != 0 THEN 1 ELSE 0 END) AS reconciled
             FROM transactions
             WHERE is_deleted = 0
               AND (
                   (debit_account IN ($placeholders) AND credit_account = ?)
                   OR (credit_account IN ($placeholders) AND debit_account = ?)
               )"
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $waiting = (int)($row['waiting'] ?? 0);
        $reconciled = (int)($row['reconciled'] ?? 0);
    }
} catch (Exception $e) {
    $reconciled = 0;
    $waiting = 0;
}

$total = $reconciled + $waiting;
$pct = $total > 0 ? round($reconciled / $total * 100) : 0;
$badgeClass = $waiting > 0 ? 'dash-widget-badge warn' : 'dash-widget-badge';
?>
<span class="<?php echo $badgeClass; ?>" data-widget-badge><?php echo htmlspecialchars((string)$waiting); ?> waiting</span>
<?php if ($total === 0): ?>
    <div class="w-empty">No bank lines to reconcile yet.</div>
<?php else: ?>
    <div class="w-big-num"><?php echo number_format($reconciled); ?></div>
    <div class="w-big-label">of <?php echo number_format($total); ?> bank lines reconciled</div>
    <div class="w-progress"><span style="width:<?php echo (int)$pct; ?>%"></span></div>
    <div class="w-progress-meta">
        <span><?php echo (int)$pct; ?>% reconciled</span>
        <span class="muted"><?php echo number_format($waiting); ?> waiting</span>
    </div>
<?php endif; ?>
<div class="dash-widget-footer">
    <a href="reconcile_transactions.php" class="button button-sm">Reconcile Transactions</a>
</div>