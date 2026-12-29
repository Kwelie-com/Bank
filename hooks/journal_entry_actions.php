<?php
$entry = $context['entry'] ?? null;
if (!$entry) {
    return null;
}

$stmt_bank = $GLOBALS['pdo']->prepare("SELECT id FROM modules WHERE path = 'Bank'");
$stmt_bank->execute();
$bank_module_id = $stmt_bank->fetchColumn();

if ($bank_module_id && $entry['module_id'] == $bank_module_id) {
    echo '<a href="unreconcile_transactions.php?id=' . htmlspecialchars($entry['id']) . '" class="button" style="background-color: var(--color-muted);">Un-reconcile</a>';
    return true;
}
return null;
?>
