<?php
/**
 * Widget Name: Bank Account Balances
 * Description: A list of all bank accounts and their current balances.
 * Required Role: bank_accounts
 */

if (!defined('CORE_PATH')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

require_once(CORE_PATH . 'accounts.php');

$bankModuleConfig = [];
$bankConfigFile = MODULES_PATH . 'Bank/config.php';
if (is_file($bankConfigFile)) {
    $cfg = include $bankConfigFile;
    if (is_array($cfg)) {
        $bankModuleConfig = $cfg;
    }
}
$bankParent = $bankModuleConfig['bank_account_parent'] ?? '1130';

$bankAccounts = [];
try {
    $stmt = $pdo->prepare("SELECT code, name FROM accounts WHERE parent = ? ORDER BY code");
    $stmt->execute([$bankParent]);
    $bankAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $bankAccounts = [];
}
?>
<?php if (empty($bankAccounts)): ?>
    <div class="w-empty">No bank accounts configured.</div>
<?php else: ?>
    <table class="w-list">
        <tbody>
            <?php foreach ($bankAccounts as $acct):
                $bal = calculateAccountBalance($pdo, $acct['code']); ?>
                <tr>
                    <td><?php echo htmlspecialchars($acct['name']); ?></td>
                    <td class="num" style="<?php echo $bal < 0 ? 'color:var(--color-danger);font-weight:700;' : ''; ?>">
                        <?php echo number_format($bal, 2); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="dash-widget-footer">
        <a href="manage_bank_accounts.php" class="button button-sm">Manage Bank Accounts</a>
    </div>
<?php endif; ?>