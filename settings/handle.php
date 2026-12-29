<?php
if (!function_exists('bank_settings_handle')) {
    function bank_settings_handle(PDO $pdo, int $userId, array $post): array {
        $parent      = trim((string)($post['bank_account_parent'] ?? ''));
        $unallocated = trim((string)($post['unallocated_account_code'] ?? ''));
        if ($parent === '' || $unallocated === '') {
            return ['error' => 'Both the Parent for Bank Accounts and the Unallocated/Suspense Account are required.'];
        }
        $configData = [
            'bank_account_parent'      => $parent,
            'unallocated_account_code' => $unallocated,
        ];
        $moduleConfigPath = __DIR__ . '/../config.php';
        $phpConfigString = "<?php\n// Bank Module Configuration\nreturn " . var_export($configData, true) . ";\n";
        if (file_put_contents($moduleConfigPath, $phpConfigString) === false) {
            return ['error' => 'Failed to write the Bank module config file. Check file permissions for: ' . $moduleConfigPath];
        }
        return ['flash' => 'Bank settings saved.'];
    }
}