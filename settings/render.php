<?php
$cfg = require __DIR__ . '/../config.php';
if (!is_array($cfg)) $cfg = [];
$selParent  = $cfg['bank_account_parent'] ?? '1130';
$selUnalloc = $cfg['unallocated_account_code'] ?? '1300';

if (!function_exists('bank_settings_build_asset_tree')) {
    function bank_settings_build_asset_tree(array $elements, $parentId = null): array {
        $branch = [];
        foreach ($elements as $element) {
            if ($element['parent'] == $parentId) {
                $children = bank_settings_build_asset_tree($elements, $element['code']);
                if ($children) $element['children'] = $children;
                $branch[] = $element;
            }
        }
        return $branch;
    }
    function bank_settings_render_asset_options(array $tree, string $selectedValue, int $level = 0): void {
        $indent = str_repeat("\u{00A0}", $level * 3);
        foreach ($tree as $account) {
            $selected = ($account['code'] === $selectedValue) ? ' selected' : '';
            echo '<option value="' . htmlspecialchars($account['code']) . '"' . $selected . '>';
            echo $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')';
            echo '</option>';
            if (!empty($account['children'])) {
                bank_settings_render_asset_options($account['children'], $selectedValue, $level + 1);
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT code, name, parent FROM accounts WHERE LOWER(account_type) = 'asset' ORDER BY code ASC");
$stmt->execute();
$allAssetAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
$assetTree = bank_settings_build_asset_tree($allAssetAccounts);
?>
<section>
    <h2>Bank</h2>
    <p>Set the default accounts the Bank module uses: the parent under which new bank accounts are created, and the suspense account where unmatched imported transactions land before reconciliation. These take effect immediately for new bank accounts and imports &mdash; existing accounts are not moved.</p>

    <div class="form-container">
        <form method="post" id="bank-settings-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="bank">
            <input type="hidden" name="action" value="save">

            <div class="top-info-flex">
                <div>
                    <label for="bank_account_parent">Parent for Bank Accounts</label>
                    <select id="bank_account_parent" name="bank_account_parent" required>
                        <option value="">Select Parent Account...</option>
                        <?php bank_settings_render_asset_options($assetTree, $selParent); ?>
                    </select>
                    <small>All new bank accounts will be created under this parent account.</small>
                </div>
                <div>
                    <label for="unallocated_account_code">Unallocated/Suspense Account</label>
                    <select id="unallocated_account_code" name="unallocated_account_code" required>
                        <option value="">Select Unallocated Account...</option>
                        <?php bank_settings_render_asset_options($assetTree, $selUnalloc); ?>
                    </select>
                    <small>Transactions from imports are temporarily posted here before reconciliation.</small>
                </div>
            </div>

            <div class="button-container">
                <button type="submit" class="button">Save settings</button>
            </div>
        </form>
    </div>
</section>