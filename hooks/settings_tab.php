<?php
$context['tabs'][] = [
    'key'           => 'bank',
    'label'         => 'Bank',
    'order'         => 40,
    'required_role' => ['module_activate'],
    'render_file'   => __DIR__ . '/../settings/render.php',
    'handle_file'   => __DIR__ . '/../settings/handle.php',
    'handle_fn'     => 'bank_settings_handle',
];