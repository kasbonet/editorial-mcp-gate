# Register a custom MCP tool

Use the `editorial_mcp_gate_register_tools` action from a trusted plugin. Use a prefix you own and an ASCII tool name. Add the custom tool to a connection's allowlist in WordPress before calling it.

```php
<?php
/**
 * Plugin Name: Example Editorial Tool
 */
add_action(
	'editorial_mcp_gate_register_tools',
	static function ( \EditorialMCPGate\Registry $registry ): void {
		$registry->register(
			'example_has_description',
			'Check whether this site has a public description.',
			array(),
			array(),
			'read',
			static fn( array $args ): bool => current_user_can( 'read' ),
			static fn( array $args ): array => array(
				'has_description' => '' !== trim( (string) get_option( 'blogdescription' ) ),
			)
		);
	}
);
```

`register()` accepts the name, description, WordPress REST schema properties, required property names, effect, permission callback and handler. It returns false for invalid or duplicate registrations. Use the JSON Schema subset supported by WordPress REST. External references and MCP argument-to-header mirroring are unavailable for custom tools.

The permission callback receives the validated and sanitized arguments. Authorize with a literal `true` after checking the relevant object capabilities, status and ownership. The handler receives the same arguments under the connection's WordPress user. Return JSON-compatible arrays or scalars on success, and a `WP_Error` on failure. Error messages from plugin handlers stay server-side.

Effects are `read`, `write` and `approval`. Use `approval` for operations that change shared state or need human review. Keep permission callbacks side-effect free. Sanitize or normalize data for the exact WordPress sink, and make the handler and the approval preview agree about what will be applied. Avoid accepting credentials as tool arguments or exposing them in results. Other installed PHP plugins are part of the trust boundary.

Read [architecture](architecture.md) and [security](../SECURITY.md) before adding a write tool.
