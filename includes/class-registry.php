<?php
/**
 * Typed tool definitions and scope checks.
 *
 * @package EditorialMCPGate
 */

namespace EditorialMCPGate;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Registry {
	private array $tools = array();

	public static function build(): self {
		$registry = new self();
		Editorial::register( $registry );
		do_action( 'editorial_mcp_gate_register_tools', $registry );
		return $registry;
	}

	/**
	 * Register a unique tool with a WordPress REST-compatible JSON Schema.
	 * Trusted plugins must declare mutation effects and their capability callback.
	 *
	 * @param string   $name        Unique ASCII tool name.
	 * @param string   $description Short client-facing description.
	 * @param array    $properties  WordPress REST JSON Schema properties.
	 * @param array    $required    Required property names.
	 * @param string   $effect      Read, write, or approval.
	 * @param callable $permission  Receives arguments and returns a strict boolean.
	 * @param callable $handler     Receives arguments and returns JSON-compatible data or WP_Error.
	 */
	public function register(
		string $name,
		string $description,
		array $properties,
		array $required,
		string $effect,
		callable $permission,
		callable $handler
	): bool {
		if ( ! preg_match( '/^[a-z][a-z0-9_]{2,79}$/D', $name ) || isset( $this->tools[ $name ] )
			|| ! in_array( $effect, array( 'read', 'write', 'approval' ), true ) || ! self::plain_schema( $properties ) ) {
			return false;
		}
		$this->tools[ $name ] = array(
			'name'        => $name,
			'description' => sanitize_text_field( $description ),
			'inputSchema' => array(
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => $required,
				'additionalProperties' => false,
			),
			'effect'      => $effect,
			'permission'  => $permission,
			'handler'     => $handler,
		);
		return true;
	}

	private static function plain_schema( array $schema ): bool {
		foreach ( $schema as $key => $value ) {
			if ( in_array( $key, array( 'x-mcp-header', '$ref' ), true )
				|| ( is_array( $value ) && ! self::plain_schema( $value ) )
				|| is_object( $value ) || is_resource( $value ) ) {
				return false;
			}
		}
		return true;
	}

	public function all(): array {
		return $this->tools;
	}

	public function allowed( object $connection, array $tool ): bool {
		$allowed = json_decode( $connection->tools, true );
		return is_array( $allowed ) && in_array( $tool['name'], $allowed, true )
			&& ( 'read' === $tool['effect'] || (bool) $connection->can_write );
	}

	public function describe( object $connection ): array {
		$tools = array();
		foreach ( $this->tools as $tool ) {
			if ( ! $this->allowed( $connection, $tool ) ) {
				continue;
			}
			$schema               = $tool['inputSchema'];
			$schema['properties'] = (object) $schema['properties'];
			$tools[]              = array(
				'name'        => $tool['name'],
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'readOnlyHint' => 'read' === $tool['effect'],
				),
			);
		}
		return $tools;
	}

	public function prepare( object $connection, string $name, array $args ): array|WP_Error {
		$tool = $this->tools[ $name ] ?? null;
		if ( ! $tool || ! $this->allowed( $connection, $tool ) ) {
			return new WP_Error( 'tool_denied' );
		}
		if ( true !== rest_validate_value_from_schema( $args, $tool['inputSchema'], 'arguments' ) ) {
			return new WP_Error( 'invalid_arguments' );
		}
		$clean = rest_sanitize_value_from_schema( $args, $tool['inputSchema'], 'arguments' );
		if ( is_wp_error( $clean ) || ! is_array( $clean ) ) {
			return new WP_Error( 'invalid_arguments' );
		}
		// Only literal true authorizes a tool. Errors and other truthy values deny.
		if ( true !== ( $tool['permission'] )( $clean ) ) {
			return new WP_Error( 'permission_denied' );
		}
		return array( $tool, $clean );
	}
}
