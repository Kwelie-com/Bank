<?php
$context['types'][] = [
    'type'         => 'bank_journal_entry',
    'label'        => 'Bank Reconciliation',
    'module_path'  => 'Bank',
    'handler_file' => __DIR__ . '/../document_entity.php',
    'exists_fn'    => 'bank_document_entity_exists',
    'label_fn'     => 'bank_document_entity_label',
    'options_fn'   => 'bank_document_entity_options',
];