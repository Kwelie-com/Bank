<?php
require_once dirname(__DIR__) . '/actions/bank_actions.php';

foreach (bank_action_definitions() as $def) {
    $context['actions'][] = $def;
}