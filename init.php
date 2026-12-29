<?php
if (!defined('CONFIG_LOADED')) {
    require_once(__DIR__ . '/../config.php');
}
require_once(CORE_PATH . 'accounts.php');

$moduleManifestPath = __DIR__ . '/module.json';
$moduleConfigPath = __DIR__ . '/config.php';

if (!file_exists($moduleManifestPath)) die("Module manifest file not found for Bank module.");
if (!file_exists($moduleConfigPath)) die("Module config file not found. Please activate through the Module Manager UI.");

$manifest = json_decode(file_get_contents($moduleManifestPath), true);
$bankModuleConfig = require($moduleConfigPath);
$moduleName = $manifest['name'] ?? 'Bank';
$modulePath = basename(__DIR__);

try {
    if (!isset($pdo) || !$pdo instanceof PDO) {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
} catch (PDOException $e) {
    die("Database Connection Failed in Bank init: " . $e->getMessage());
}

$stmt = $pdo->prepare("SELECT * FROM modules WHERE path = :path");
$stmt->execute([':path' => $modulePath]);
if ($stmt->fetch(PDO::FETCH_ASSOC)) {
    die("Module '$moduleName' is already installed.\n");
}

function getDescendantAccounts($pdo, $parentCode) {
    $accounts = [];
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE parent = :parent");
    $stmt->execute([':parent' => $parentCode]);
    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($children as $child) {
        $accounts[] = $child;
        $descendants = getDescendantAccounts($pdo, $child['code']);
        $accounts = array_merge($accounts, $descendants);
    }
    return $accounts;
}

$pdo->beginTransaction();
try {
    $stmtOrder = $pdo->prepare("SELECT order_num FROM menu_items WHERE name = 'Help' AND parent_id IS NULL LIMIT 1");
    $stmtOrder->execute();
    $helpOrderNum = $stmtOrder->fetchColumn();
    if ($helpOrderNum) {
        $nextOrder = (int)$helpOrderNum - 1;
    } else {
        $stmtMax = $pdo->prepare("SELECT MAX(order_num) as max_order FROM menu_items WHERE parent_id IS NULL AND order_num < 900");
        $stmtMax->execute();
        $maxOrder = $stmtMax->fetchColumn();
        $nextOrder = $maxOrder ? (int)$maxOrder + 1 : 1;
    }

    $stmt = $pdo->prepare("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role) VALUES (:name, :url, :parent_id, :order_num, :is_dropdown, :is_visible, :is_system, :required_role)");
    $stmt->execute([':name' => 'Bank', ':url' => null, ':parent_id' => null, ':order_num' => $nextOrder, ':is_dropdown' => 1, ':is_visible' => 1, ':is_system' => 0, ':required_role' => 'bank_accounts']);
    $parentId = $pdo->lastInsertId();

    $menuItemsToAdd = [
        ['name' => 'Bank Accounts', 'url' => 'manage_bank_accounts.php', 'role' => 'bank_accounts'],
        ['name' => 'Import Bank Statements', 'url' => 'import_bank_statement.php', 'role' => 'bank_accounts_import'],
        ['name' => 'Reconcile Transactions', 'url' => 'reconcile_transactions.php', 'role' => 'bank_accounts_reconcile'],
        ['name' => 'Bank Statement', 'url' => 'bankreport.php', 'role' => 'bank_accounts_statement'],
    ];
    $orderNum = 1;
    foreach ($menuItemsToAdd as $menuItem) {
        $stmt->execute([
            ':name' => $menuItem['name'], ':url' => $menuItem['url'], ':parent_id' => $parentId,
            ':order_num' => $orderNum++, ':is_dropdown' => 0, ':is_visible' => 1,
            ':is_system' => 0, ':required_role' => $menuItem['role']
        ]);
    }

    $helpStmt = $pdo->prepare("SELECT id FROM menu_items WHERE name = 'Help' AND parent_id IS NULL");
    $helpStmt->execute();
    $helpParentId = $helpStmt->fetchColumn();
    if ($helpParentId) {
        $stmt->execute([
            ':name' => 'Bank Module',
            ':url' => '#help-bank',
            ':parent_id' => $helpParentId,
            ':order_num' => 10,
            ':is_dropdown' => 0,
            ':is_visible' => 1,
            ':is_system' => 0,
            ':required_role' => 'bank_accounts'
        ]);
    }

    $rolesToAdd = [
        'bank_accounts', 'bank_accounts_add', 'bank_accounts_delete',
        'bank_accounts_import', 'bank_accounts_reconcile', 'bank_accounts_statement'
    ];
    $stmtRole = $pdo->prepare("INSERT OR IGNORE INTO roles (name, is_system) VALUES (?, 0)");
    foreach ($rolesToAdd as $roleName) {
        $stmtRole->execute([$roleName]);
    }

    $stmtModule = $pdo->prepare("INSERT INTO modules (name, path, is_active) VALUES (:name, :path, 1)");
    $stmtModule->execute([':name' => $moduleName, ':path' => $modulePath]);
    $moduleId = $pdo->lastInsertId();

    require_once(CORE_PATH . 'users.php');
    stampRoleModuleId($pdo, (int)$moduleId, $rolesToAdd);

    function copy_recursive_bank($src, $dst) {
        if (is_dir($src)) {
            if (!is_dir($dst)) mkdir($dst, 0777, true);
            $files = scandir($src);
            foreach ($files as $file) {
                if ($file != "." && $file != "..") copy_recursive_bank("$src/$file", "$dst/$file");
            }
        } else if (file_exists($src)) {
            copy($src, $dst);
        }
    }

    $moduleFiles = [
        'add_bank_account.php', 'import_bank_statement.php', 'manage_bank_accounts.php',
        'reconcile_transactions.php', 'unreconcile_transactions.php', 'bankreport.php',
        'account_options.php'
    ];
    foreach ($moduleFiles as $file) {
        if (!copy(__DIR__ . '/' . $file, PUBLIC_PATH . $file)) {
            throw new Exception("Failed to copy $file to public/.");
        }
    }

    copy_recursive_bank(__DIR__ . '/bankstatment', PUBLIC_PATH . 'documents/type/bankstatment');
    if (file_exists(__DIR__ . '/Default_Bank_Statement.layout')) {
        copy(__DIR__ . '/Default_Bank_Statement.layout', PUBLIC_PATH . 'documents/Default_Bank_Statement.layout');
    }
    if (is_dir(__DIR__ . '/help')) {
        copy_recursive_bank(__DIR__ . '/help', PUBLIC_PATH . 'help/bank');
    }

    $bankAccountParent = $bankModuleConfig['bank_account_parent'];
    $bankAccounts = getDescendantAccounts($pdo, $bankAccountParent);
    $allBankCodes = array_map(fn($a) => $a['code'], $bankAccounts);
    $allBankCodes[] = $bankAccountParent;
    if (!empty($allBankCodes)) {
        $placeholders = rtrim(str_repeat('?,', count($allBankCodes)), ',');
        $pdo->prepare("UPDATE accounts SET module_id = ? WHERE code IN ($placeholders)")->execute(array_merge([$moduleId], $allBankCodes));
    }

    $pdo->commit();
    echo "Module '$moduleName' installed successfully.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("Error during installation: " . $e->getMessage() . "\n");
}
