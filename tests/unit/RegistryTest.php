<?php
declare(strict_types=1);

namespace EditorialMCPGate;

use PHPUnit\Framework\TestCase;

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

// Registry definition checks are pure. The HTTP suite exercises actual WP validators and capabilities.
function sanitize_text_field(string $value): string {
    return trim(strip_tags($value));
}
require_once __DIR__ . '/../../includes/class-registry.php';

final class RegistryTest extends TestCase {
    public function testDuplicateAndInvalidDefinitionsAreRejected(): void {
        $registry = new Registry();
        $callback = static fn() => true;
        self::assertTrue($registry->register('example_test', 'fixture', [], [], 'read', $callback, $callback));
        self::assertFalse($registry->register('example_test', 'replacement', [], [], 'write', $callback, $callback));
        self::assertFalse($registry->register('bad name', 'fixture', [], [], 'read', $callback, $callback));
        self::assertFalse($registry->register('bad_effect', 'fixture', [], [], 'destroy', $callback, $callback));
        self::assertFalse($registry->register('bad_schema', 'fixture', ['test' => ['x-mcp-header' => 'Test']], [], 'read', $callback, $callback));
        self::assertSame('fixture', $registry->all()['example_test']['description']);
    }

    public function testWriteRequiresBothScopeAndWritePermission(): void {
        $registry = new Registry();
        $callback = static fn() => true;
        $registry->register('example_read', 'read', [], [], 'read', $callback, $callback);
        $registry->register('example_write', 'write', [], [], 'approval', $callback, $callback);
        $row = (object) ['tools' => '["example_read","example_write"]', 'can_write' => 0];
        self::assertSame(['example_read'], array_column($registry->describe($row), 'name'));
        $row->can_write = 1;
        self::assertSame(['example_read', 'example_write'], array_column($registry->describe($row), 'name'));
        $row->tools = '[]';
        self::assertSame([], $registry->describe($row));
    }
}
