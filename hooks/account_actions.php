<?php
$account = $context['account'] ?? null;
if (!$account) {
    return null;
}

$bankModuleConfig = require(MODULES_PATH . 'Bank/config.php');
$bankAccountParent = $bankModuleConfig['bank_account_parent'] ?? '1130';

if ($account['code'] === $bankAccountParent) {
    echo '<a href="manage_bank_accounts.php" class="button">Manage Bank Accounts</a>';
    return true;
}
return null;
?>
