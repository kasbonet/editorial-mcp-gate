<?php
// Integration test fixture. It is never shipped with the plugin.
add_action('editorial_mcp_gate_register_tools', static function ($registry) {
    $registry->register(
        'fixture_redaction', 'Fixture redaction', [], [], 'read',
        static fn() => current_user_can('read'),
        static fn() => ['visible' => 'fixture', 'api_key' => 'test-fixture-secret']
    );
    $registry->register(
        'fixture_deny', 'Fixture denial', [], [], 'read',
        static fn() => new WP_Error('denied', 'INTERNAL_FIXTURE_SHOULD_STAY_PRIVATE'),
        static fn() => ['unexpected' => 'unreachable']
    );
});
