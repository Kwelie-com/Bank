<?php

if (!isset($context['widgets']) || !is_array($context['widgets'])) {
    return;
}

$bank_widgets = [
    [
        'name' => 'Unreconciled Items',
        'description' => 'Shows the most recent unreconciled transactions waiting to be reconciled, with a button to open the Reconcile Transactions page.',
        'file' => 'private/modules/Bank/widgets/unreconciled_count_widget.php',
        'required_role' => 'bank_accounts_reconcile'
    ],
    [
        'name' => 'Bank Account Balances',
        'description' => 'A list of all bank accounts and their current balances.',
        'file' => 'private/modules/Bank/widgets/bank_balances_widget.php',
        'required_role' => 'bank_accounts'
    ],
    [
        'name' => 'Bank Cash Flow (6 Months)',
        'description' => 'Monthly money in vs money out across all bank accounts for the last six months.',
        'file' => 'private/modules/Bank/widgets/bank_monthly_flow_widget.php',
        'required_role' => 'bank_accounts'
    ],
    [
        'name' => 'Bank Reconciliation Progress',
        'description' => 'How many bank lines are reconciled vs still waiting, with a progress bar.',
        'file' => 'private/modules/Bank/widgets/bank_reconciliation_progress_widget.php',
        'required_role' => 'bank_accounts_reconcile'
    ]
];

foreach ($bank_widgets as $widget) {
    $context['widgets'][] = $widget;
}
