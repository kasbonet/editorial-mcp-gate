<?php
/**
 * Site administration and human approval.
 *
 * @package EditorialMCPGate
 */

namespace EditorialMCPGate;

defined( 'ABSPATH' ) || exit;

final class Admin {
	private static string $tab     = 'dashboard';
	private static ?string $token  = null;
	private static ?string $notice = null;
	private static bool $success   = false;

	public static function register(): void {
		$hook = add_menu_page(
			'Editorial MCP Gate',
			'Editorial MCP Gate',
			'manage_options',
			'editorial-mcp-gate',
			array( self::class, 'screen' ),
			'dashicons-shield-alt'
		);
		add_action( 'load-' . $hook, array( self::class, 'load' ) );
	}

	private static function tabs(): array {
		return array(
			'dashboard'   => __( 'Dashboard', 'editorial-mcp-gate' ),
			'connections' => __( 'Connections', 'editorial-mcp-gate' ),
			'tools'       => __( 'Available Tools', 'editorial-mcp-gate' ),
			'permissions' => __( 'Permissions', 'editorial-mcp-gate' ),
			'activity'    => __( 'Activity Logs', 'editorial-mcp-gate' ),
			'security'    => __( 'Security', 'editorial-mcp-gate' ),
			'docs'        => __( 'Documentation', 'editorial-mcp-gate' ),
		);
	}

	public static function load(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'editorial-mcp-gate' ) );
		}
		global $wpdb;
		$show_errors = $wpdb->hide_errors();
		try {
			Store::install();
			// A GET tab only selects a view. Every state-changing POST has a nonce below.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tab       = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			self::$tab = isset( self::tabs()[ $tab ] ) ? $tab : 'dashboard';
			$file      = dirname( __DIR__ ) . '/editorial-mcp-gate.php';
			wp_enqueue_style( 'editorial-mcp-gate', plugins_url( 'assets/admin.css', $file ), array(), VERSION );
			if ( 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && Store::ready() ) {
				check_admin_referer( 'emg_' . self::$tab );
				self::process();
			}
		} finally {
			$wpdb->show_errors( $show_errors );
		}
	}

	private static function post( string $name ): string {
		// All callers run after check_admin_referer() in load().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	private static function process(): void {
		$action = self::post( 'emg_action' );
		$id     = absint( self::post( 'emg_id' ) );
		if ( 'connections' === self::$tab && 'create' === $action ) {
			self::create();
			return;
		}
		if ( 'connections' === self::$tab && 'revoke' === $action ) {
			self::$success = Store::revoke( $id );
			self::$notice  = self::$success ? __( 'Connection revoked.', 'editorial-mcp-gate' ) : __( 'Connection unavailable.', 'editorial-mcp-gate' );
			return;
		}
		if ( 'permissions' === self::$tab && in_array( $action, array( 'approve', 'reject' ), true ) ) {
			$result        = Server::review( $id, 'approve' === $action );
			self::$success = in_array( $result, array( 'approved', 'rejected' ), true );
			$messages      = array(
				'approved' => __( 'Change approved and applied.', 'editorial-mcp-gate' ),
				'rejected' => __( 'Change rejected.', 'editorial-mcp-gate' ),
			);
			self::$notice  = $messages[ $result ] ?? __( 'The change could not be applied. Request a fresh review.', 'editorial-mcp-gate' );
		}
	}

	private static function create(): void {
		$user  = absint( self::post( 'emg_user' ) );
		$label = self::post( 'emg_label' );
		$write = 'yes' === self::post( 'emg_write' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by load().
		$posted = isset( $_POST['emg_tools'] ) && is_array( $_POST['emg_tools'] ) ? map_deep( wp_unslash( $_POST['emg_tools'] ), 'sanitize_key' ) : array();
		$list   = array();
		foreach ( Registry::build()->all() as $name => $tool ) {
			if ( in_array( $name, $posted, true ) && ( $write || 'read' === $tool['effect'] ) ) {
				$list[] = $name;
			}
		}
		if ( '' === $label || strlen( $label ) > 100 || ! $list || ! Store::member( $user ) || ! Server::secure_transport() ) {
			self::$notice = __( 'Enter a label, a valid site user ID and at least one tool. A secure connection is required.', 'editorial-mcp-gate' );
			return;
		}
		self::$token   = Store::issue( $label, $user, $list, $write );
		self::$success = null !== self::$token;
		self::$notice  = self::$success ? __( 'Connection created.', 'editorial-mcp-gate' ) : __( 'Could not create the connection.', 'editorial-mcp-gate' );
	}

	private static function url( string $tab ): string {
		return add_query_arg(
			array(
				'page' => 'editorial-mcp-gate',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	public static function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap emg">
			<h1>Editorial MCP Gate</h1>
			<nav class="emg-nav" aria-label="<?php esc_attr_e( 'Editorial MCP Gate sections', 'editorial-mcp-gate' ); ?>">
				<?php foreach ( self::tabs() as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" <?php echo self::$tab === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( self::$notice ) : ?>
				<div class="notice <?php echo self::$success ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( self::$notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! Store::ready() ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The database could not be initialized. Check the WordPress database permissions.', 'editorial-mcp-gate' ); ?></p></div>
			<?php else : ?>
				<?php self::panel(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function panel(): void {
		switch ( self::$tab ) {
			case 'connections':
				self::connections();
				break;
			case 'tools':
				self::tools();
				break;
			case 'permissions':
				self::approvals();
				break;
			case 'activity':
				self::activity();
				break;
			case 'security':
				self::security();
				break;
			case 'docs':
				self::docs();
				break;
			default:
				self::dashboard();
		}
	}

	private static function endpoint(): void {
		?>
		<p><label for="emg-endpoint"><?php esc_html_e( 'MCP endpoint', 'editorial-mcp-gate' ); ?></label></p>
		<input id="emg-endpoint" class="emg-code" dir="ltr" type="url" readonly value="<?php echo esc_attr( rest_url( Server::NS . Server::PATH ) ); ?>">
		<?php
	}

	private static function dashboard(): void {
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Connect an editorial assistant', 'editorial-mcp-gate' ); ?></h2>
			<p><?php esc_html_e( 'Create a site connection, choose its tools and use the credential with a Streamable HTTP client.', 'editorial-mcp-gate' ); ?></p>
			<?php self::endpoint(); ?>
			<p><a class="button button-primary" href="<?php echo esc_url( self::url( 'connections' ) ); ?>"><?php esc_html_e( 'Manage connections', 'editorial-mcp-gate' ); ?></a></p>
		</section>
		<?php
	}

	private static function connections(): void {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, label, user_id, can_write, tools, expires FROM %i WHERE expires > %d ORDER BY id DESC LIMIT 100', Store::table( 'connections' ), time() )
		);
		?>
		<?php if ( self::$token ) : ?>
			<section class="emg-card">
				<h2><label for="emg-token"><?php esc_html_e( 'Copy your connection token now', 'editorial-mcp-gate' ); ?></label></h2>
				<input id="emg-token" class="emg-code" dir="ltr" type="text" autocomplete="off" spellcheck="false" readonly value="<?php echo esc_attr( self::$token ); ?>">
				<p><?php esc_html_e( 'WordPress shows this token once. Save it in your MCP client’s secret store.', 'editorial-mcp-gate' ); ?></p>
			</section>
		<?php endif; ?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Create connection', 'editorial-mcp-gate' ); ?></h2>
			<form method="post" action="<?php echo esc_url( self::url( 'connections' ) ); ?>">
				<?php wp_nonce_field( 'emg_connections' ); ?>
				<input type="hidden" name="emg_action" value="create">
				<div class="emg-fields">
					<label><?php esc_html_e( 'Label', 'editorial-mcp-gate' ); ?><input name="emg_label" type="text" maxlength="100" required></label>
					<label><?php esc_html_e( 'WordPress user ID', 'editorial-mcp-gate' ); ?><input name="emg_user" type="number" min="1" required></label>
				</div>
				<p class="description"><?php esc_html_e( 'Use a dedicated site user with the minimum capabilities needed.', 'editorial-mcp-gate' ); ?></p>
				<p><label><input type="checkbox" name="emg_write" value="yes"><?php esc_html_e( 'Enable writes for this connection', 'editorial-mcp-gate' ); ?></label></p>
				<fieldset class="emg-tool-grid">
					<legend><?php esc_html_e( 'Allowed tools', 'editorial-mcp-gate' ); ?></legend>
					<?php foreach ( Registry::build()->all() as $tool ) : ?>
						<label><input name="emg_tools[]" type="checkbox" value="<?php echo esc_attr( $tool['name'] ); ?>" <?php checked( in_array( $tool['name'], array( 'wp_site_info', 'wp_search_content', 'wp_list_terms' ), true ) ); ?>>
							<code dir="ltr"><?php echo esc_html( $tool['name'] ); ?></code> <span><?php echo esc_html( self::effect( $tool['effect'] ) ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Create 30-day connection', 'editorial-mcp-gate' ) ); ?>
			</form>
		</section>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Active connections', 'editorial-mcp-gate' ); ?></h2>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No active connections.', 'editorial-mcp-gate' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
				<div class="emg-entry">
					<div>
						<strong><?php echo esc_html( $row->label ); ?></strong>
						<p>
						<?php
						printf(
							/* translators: 1: connection ID, 2: WordPress user ID, 3: expiration. */
							esc_html__( 'Connection %1$d · User %2$d · Expires %3$s', 'editorial-mcp-gate' ),
							(int) $row->id,
							(int) $row->user_id,
							esc_html( self::date( $row->expires ) )
						);
						?>
						</p>
						<code dir="ltr"><?php echo esc_html( implode( ', ', (array) json_decode( $row->tools, true ) ) ); ?></code>
					</div>
					<?php self::action_form( 'connections', 'revoke', (int) $row->id, __( 'Revoke', 'editorial-mcp-gate' ) ); ?>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	private static function effect( string $effect ): string {
		return array(
			'read'     => __( 'Read only', 'editorial-mcp-gate' ),
			'write'    => __( 'Write', 'editorial-mcp-gate' ),
			'approval' => __( 'Requires approval', 'editorial-mcp-gate' ),
		)[ $effect ];
	}

	private static function tools(): void {
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Available Tools', 'editorial-mcp-gate' ); ?></h2>
			<?php foreach ( Registry::build()->all() as $tool ) : ?>
				<div class="emg-entry">
					<div><strong><code dir="ltr"><?php echo esc_html( $tool['name'] ); ?></code></strong>
					<p><?php echo esc_html( $tool['description'] ); ?></p></div>
					<span><?php echo esc_html( self::effect( $tool['effect'] ) ); ?></span>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	private static function approvals(): void {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.id, a.connection_id, a.tool, a.payload, a.expires, c.label, c.user_id FROM %i a INNER JOIN %i c ON c.id = a.connection_id WHERE a.expires > %d AND c.expires > %d ORDER BY a.id ASC LIMIT 50',
				Store::table( 'approvals' ),
				Store::table( 'connections' ),
				time(),
				time()
			)
		);
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Pending approvals', 'editorial-mcp-gate' ); ?></h2>
			<p><?php esc_html_e( 'Review the requested arguments. Approval applies the change as the connection’s WordPress user.', 'editorial-mcp-gate' ); ?></p>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No pending changes.', 'editorial-mcp-gate' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $rows as $row ) : ?>
				<article class="emg-review">
					<h3><code dir="ltr"><?php echo esc_html( $row->tool ); ?></code> <bdi>#<?php echo (int) $row->id; ?></bdi></h3>
					<p>
					<?php
					printf(
						/* translators: 1: connection label, 2: WordPress user ID, 3: expiration. */
						esc_html__( '%1$s · User %2$d · Expires %3$s', 'editorial-mcp-gate' ),
						esc_html( $row->label ),
						(int) $row->user_id,
						esc_html( self::date( $row->expires ) )
					);
					?>
					</p>
					<pre dir="ltr"><?php echo esc_html( wp_json_encode( json_decode( $row->payload ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
					<div class="emg-actions">
						<?php
						self::action_form( 'permissions', 'approve', (int) $row->id, __( 'Approve and apply', 'editorial-mcp-gate' ) );
						self::action_form( 'permissions', 'reject', (int) $row->id, __( 'Reject', 'editorial-mcp-gate' ) );
						?>
					</div>
				</article>
			<?php endforeach; ?>
		</section>
		<?php
	}

	private static function action_form( string $tab, string $action, int $id, string $text ): void {
		?>
		<form method="post" action="<?php echo esc_url( self::url( $tab ) ); ?>">
			<?php wp_nonce_field( 'emg_' . $tab, '_wpnonce', false ); ?>
			<input name="emg_action" type="hidden" value="<?php echo esc_attr( $action ); ?>">
			<input name="emg_id" type="hidden" value="<?php echo (int) $id; ?>">
			<button class="button <?php echo 'approve' === $action ? 'button-primary' : ''; ?>" type="submit"><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
	}

	private static function date( string $time ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $time );
	}

	private static function activity(): void {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE occurred > %d ORDER BY id DESC LIMIT 100', Store::table( 'activity' ), time() - 7 * DAY_IN_SECONDS )
		);
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Recent activity', 'editorial-mcp-gate' ); ?></h2>
			<div class="emg-table-scroll">
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Time', 'editorial-mcp-gate' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Connection', 'editorial-mcp-gate' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'editorial-mcp-gate' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Event', 'editorial-mcp-gate' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Outcome', 'editorial-mcp-gate' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( self::date( $row->occurred ) ); ?></td>
							<td><?php echo (int) $row->connection_id; ?></td><td><?php echo (int) $row->actor_id; ?></td>
							<td><code dir="ltr"><?php echo esc_html( $row->event ); ?></code></td>
							<td><code dir="ltr"><?php echo esc_html( $row->outcome ); ?></code></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No activity recorded.', 'editorial-mcp-gate' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function security(): void {
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Connection safeguards', 'editorial-mcp-gate' ); ?></h2>
			<dl>
				<dt><?php esc_html_e( 'Transport', 'editorial-mcp-gate' ); ?></dt>
				<dd><?php echo Server::secure_transport() ? esc_html__( 'Secure transport available.', 'editorial-mcp-gate' ) : esc_html__( 'HTTPS is required.', 'editorial-mcp-gate' ); ?></dd>
				<dt><?php esc_html_e( 'Rate limits', 'editorial-mcp-gate' ); ?></dt>
				<dd><?php esc_html_e( 'Per minute: 120 requests per source, 60 per connection and 10 write requests per connection.', 'editorial-mcp-gate' ); ?></dd>
				<dt><?php esc_html_e( 'Retention', 'editorial-mcp-gate' ); ?></dt>
				<dd><?php esc_html_e( 'Activity metadata is retained for seven days. Approval requests expire after 15 minutes.', 'editorial-mcp-gate' ); ?></dd>
			</dl>
		</section>
		<?php
	}

	private static function docs(): void {
		?>
		<section class="emg-card">
			<h2><?php esc_html_e( 'Connect a client', 'editorial-mcp-gate' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Create a read-only connection from the Connections tab.', 'editorial-mcp-gate' ); ?></li>
				<li><?php esc_html_e( 'Add the endpoint to a Streamable HTTP MCP client with a custom Authorization header.', 'editorial-mcp-gate' ); ?></li>
				<li><?php esc_html_e( 'Set the header value to Bearer followed by a space and your new token.', 'editorial-mcp-gate' ); ?></li>
				<li><?php esc_html_e( 'List tools and try wp_site_info. Review queued changes in Permissions.', 'editorial-mcp-gate' ); ?></li>
			</ol>
			<?php self::endpoint(); ?>
		</section>
		<?php
	}
}
