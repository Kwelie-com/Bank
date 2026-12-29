<?php
/**
 * Widget Name: Bank Cash Flow (6 Months)
 * Description: Monthly money in vs money out across all bank accounts for the last six months.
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

$bankCodes = [];
try {
    $stmt = $pdo->prepare("SELECT code FROM accounts WHERE parent = ?");
    $stmt->execute([$bankParent]);
    $bankCodes = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $bankCodes = [];
}

$labels = [];
$inData = [];
$outData = [];
if (!empty($bankCodes)) {
    $monthKeys = [];
    for ($i = 5; $i >= 0; $i--) {
        $monthKeys[] = date('Y-m', strtotime("-$i months"));
        $labels[] = date('M y', strtotime("-$i months"));
    }

    $placeholders = implode(',', array_fill(0, count($bankCodes), '?'));
    $since = date('Y-m-01', strtotime("-5 months"));
    $stmt = $pdo->prepare(
        "SELECT strftime('%Y-%m', transaction_date) AS m,
                SUM(CASE WHEN credit_account IN ($placeholders) THEN amount ELSE 0 END) AS money_in,
                SUM(CASE WHEN debit_account IN ($placeholders) THEN amount ELSE 0 END) AS money_out
         FROM transactions
         WHERE is_deleted = 0
           AND (debit_account IN ($placeholders) OR credit_account IN ($placeholders))
           AND transaction_date >= ?
         GROUP BY m"
    );
    $stmt->execute(array_merge($bankCodes, $bankCodes, $bankCodes, $bankCodes, [$since]));
    $byMonth = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $byMonth[$row['m']] = $row;
    }
    foreach ($monthKeys as $mk) {
        $row = $byMonth[$mk] ?? null;
        $inData[] = round((float)($row['money_in'] ?? 0), 2);
        $outData[] = round((float)($row['money_out'] ?? 0), 2);
    }
}
?>
<?php if (empty($bankCodes)): ?>
    <div class="w-empty">No bank accounts configured.</div>
<?php else: ?>
    <canvas id="chart_bank_monthly_flow" data-chart='{"type":"bar","data":{"labels":<?php echo json_encode($labels); ?>,"datasets":[{"label":"Money in","data":<?php echo json_encode($inData); ?>,"backgroundColor":"#059669","borderRadius":4},{"label":"Money out","data":<?php echo json_encode($outData); ?>,"backgroundColor":"#dc2626","borderRadius":4}]},"options":{"maintainAspectRatio":false,"plugins":{"legend":{"position":"bottom","labels":{"boxWidth":12,"padding":10}},"tooltip":{"callbacks":{"label":function(c){return " "+c.dataset.label+": "+c.parsed.y.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}}}},"scales":{"x":{"grid":{"display":false}},"y":{"beginAtZero":true,"ticks":{"callback":function(v){return v.toLocaleString();}}}}}}'></canvas>
<?php endif; ?>