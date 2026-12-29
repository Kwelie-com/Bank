<?php
if (!defined('CONFIG_LOADED')) {
    require_once(__DIR__ . '/../config.php');
}
global $pdo;
if (!isset($pdo) || !$pdo instanceof PDO) {
    try {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("FATAL ERROR: Database Connection Failed during Bank module deinit: " . $e->getMessage() . "\n");
    }
}

$keepLayouts = $_REQUEST['keep_layouts'] ?? false;
$modulePath = basename(__DIR__);
echo "Deinitializing module at path: $modulePath...\n";

$stmtModule = $pdo->prepare("SELECT id FROM modules WHERE path = ?");
$stmtModule->execute([$modulePath]);
$module = $stmtModule->fetch(PDO::FETCH_ASSOC);
$moduleId = $module ? (int)$module['id'] : 0;

try {
    $pdo->beginTransaction();

    $stmtParent = $pdo->prepare("SELECT id FROM menu_items WHERE name = 'Bank' AND parent_id IS NULL");
    $stmtParent->execute();
    $parentMenu = $stmtParent->fetch(PDO::FETCH_ASSOC);
    if ($parentMenu) {
        $parentId = $parentMenu['id'];
        $pdo->prepare("DELETE FROM menu_items WHERE parent_id = ?")->execute([$parentId]);
        $pdo->prepare("DELETE FROM menu_items WHERE id = ?")->execute([$parentId]);
        echo "INFO: Deleted Bank menu items.\n";
    }

    $pdo->exec("DELETE FROM menu_items WHERE name = 'Bank Module'");
    echo "INFO: Deleted Bank Module help menu item.\n";

    $rolesToRemove = [
        'bank_accounts', 'bank_accounts_add', 'bank_accounts_delete',
        'bank_accounts_import', 'bank_accounts_reconcile', 'bank_accounts_statement',
    ];
    $placeholders = rtrim(str_repeat('?,', count($rolesToRemove)), ',');
    $stmtDelRoles = $pdo->prepare("DELETE FROM roles WHERE name IN ($placeholders) AND is_system = 0");
    $stmtDelRoles->execute($rolesToRemove);
    echo "INFO: Deleted Bank roles.\n";

    if ($moduleId > 0) {
        $pdo->prepare("UPDATE accounts SET module_id = 0 WHERE module_id = ?")->execute([$moduleId]);
        $pdo->prepare("UPDATE transactions SET module_id = 0 WHERE module_id = ?")->execute([$moduleId]);
        echo "INFO: Unlinked module from accounts and transactions.\n";
    }

    $pdo->prepare("DELETE FROM modules WHERE path = ?")->execute([$modulePath]);
    echo "INFO: Deleted module record from database.\n";

    $pdo->commit();
    echo "SUCCESS: Metadata cleanup committed.\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Error during metadata cleanup: " . $e->getMessage() . "\n");
}

function rrmdir_bank($dir) {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file) {
        if ($file->isDir()) @rmdir($file->getRealPath());
        else @unlink($file->getRealPath());
    }
    @rmdir($dir);
}

$publicDir = PUBLIC_PATH;
$moduleFiles = [
    'add_bank_account.php', 'import_bank_statement.php', 'manage_bank_accounts.php',
    'reconcile_transactions.php', 'unreconcile_transactions.php', 'bankreport.php'
];
foreach ($moduleFiles as $file) {
    if (file_exists($publicDir . $file)) @unlink($publicDir . $file);
}
echo "INFO: Cleaned up public-facing PHP files.\n";

rrmdir_bank(PUBLIC_PATH . 'help/bank');
echo "INFO: Deleted Bank module help directory.\n";

if (!$keepLayouts) {
    rrmdir_bank(PUBLIC_PATH . 'documents/type/bankstatment');
    echo "INFO: Deleted document type directory.\n";
    if (file_exists(PUBLIC_PATH . 'documents/Default_Bank_Statement.layout')) {
        @unlink(PUBLIC_PATH . 'documents/Default_Bank_Statement.layout');
        echo "INFO: Deleted default layout file.\n";
    }
} else {
    echo "INFO: User chose to keep layout files.\n";
}

echo "INFO: Cleaning up dashboard widgets associated with the Bank module...\n";
try {
    $bankWidgetFiles = [
        'private/modules/Bank/widgets/unreconciled_count_widget.php',
        'private/modules/Bank/widgets/bank_balances_widget.php'
    ];
    if (!empty($bankWidgetFiles)) {
        $placeholders = rtrim(str_repeat('?,', count($bankWidgetFiles)), ',');
        $sql = "DELETE FROM user_widget_layouts WHERE widget_file IN ($placeholders)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bankWidgetFiles);
        echo "SUCCESS: Removed " . $stmt->rowCount() . " Bank widget entries from user dashboards.\n";
    }
} catch (Exception $e) {
    echo "ERROR: Could not clean up dashboard widgets. " . $e->getMessage() . "\n";
}

echo "Bank module deinitialization script finished.\n";
?>
