<?php
// Run only against an empty, disposable WordPress installation.
declare(strict_types=1);

$root = $argv[1];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$url = getenv('EMG_TEST_URL');
$network = getenv('EMG_TEST_MULTISITE') === '1';
$user = 'emg-admin';
$password = bin2hex(random_bytes(24));
$config = [
    'DB_NAME' => getenv('EMG_DB_NAME'),
    'DB_USER' => getenv('EMG_DB_USER'),
    'DB_PASSWORD' => getenv('EMG_DB_PASSWORD') ?: '',
    'DB_HOST' => getenv('EMG_DB_HOST'),
    'WP_ENVIRONMENT_TYPE' => 'local',
    'DISABLE_WP_CRON' => true,
];
foreach (['AUTH','SECURE_AUTH','LOGGED_IN','NONCE'] as $type) {
    $config[$type . '_KEY'] = bin2hex(random_bytes(32));
    $config[$type . '_SALT'] = bin2hex(random_bytes(32));
}
function config_file(string $root, array $config): void {
    $php = "<?php\n";
    foreach ($config as $key => $value) {
        $php .= 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ");\n";
    }
    file_put_contents($root . '/wp-config.php', $php . "\n\$table_prefix = 'wp_';\nrequire_once __DIR__ . '/wp-settings.php';\n");
    chmod($root . '/wp-config.php', 0600);
}

if (!isset($argv[2])) {
    config_file($root, $config);
    // WordPress derives its initial site URL from the HTTP host even during wp_install().
    $_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
    $_SERVER['PHP_SELF'] = '/wp-admin/install.php';
    define('WP_INSTALLING', true);
    require $root . '/wp-load.php';
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    add_filter('pre_wp_mail', '__return_true');
    wp_install('Editorial Test', $user, 'admin@example.invalid', true, '', $password);
    update_option('siteurl', $url);
    update_option('home', $url);
    if ($network) {
        require_once ABSPATH . 'wp-admin/includes/schema.php';
        foreach ($wpdb->tables('ms_global') as $table => $prefixedTable) {
            $wpdb->$table = $prefixedTable;
        }
        install_network();
        $domain = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
        $created = populate_network(1, $domain, 'admin@example.invalid', 'Editorial Network', '/', false);
        if (is_wp_error($created)) {
            throw new RuntimeException($created->get_error_message());
        }
        config_file($root, $config + [
            'MULTISITE' => true,
            'SUBDOMAIN_INSTALL' => false,
            'DOMAIN_CURRENT_SITE' => $domain,
            'PATH_CURRENT_SITE' => '/',
            'SITE_ID_CURRENT_SITE' => 1,
            'BLOG_ID_CURRENT_SITE' => 1,
        ]);
    }
    file_put_contents($root . '/../admin.json', json_encode(compact('user','password'), JSON_THROW_ON_ERROR));
    chmod($root . '/../admin.json', 0600);
    exit;
}

$_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
$_SERVER['REQUEST_URI'] = '/';
require $root . '/wp-load.php';
if ($argv[2] === 'quota') {
    // Preload only the final two slots, on both sides of the next minute boundary.
    // The test checks that real HTTP requests consume those slots and then return 429.
    $connectionId = (int) $argv[3];
    if (!\EditorialMCPGate\Store::connection($connectionId)) {
        throw new RuntimeException('Fixture quota connection is missing');
    }
    $now = intdiv(time(), MINUTE_IN_SECONDS) * MINUTE_IN_SECONDS;
    $key = hash_hmac('sha256', 'connection:' . $connectionId, wp_salt('nonce'));
    foreach ([$now, $now + MINUTE_IN_SECONDS] as $window) {
        $inserted = $wpdb->insert(\EditorialMCPGate\Store::table('limits'), [
            'bucket_key' => $key, 'window_start' => $window, 'hits' => 58
        ]);
        if ($inserted !== 1) {
            throw new RuntimeException('Could not seed the quota fixture');
        }
    }
    exit;
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$active = activate_plugin('editorial-mcp-gate/editorial-mcp-gate.php', '', $network);
if (is_wp_error($active)) {
    throw new RuntimeException($active->get_error_message());
}

$recipient = wp_insert_user(['user_login' => 'emg-editor', 'user_pass' => bin2hex(random_bytes(24)), 'role' => 'editor']);
$subscriber = wp_insert_user(['user_login' => 'emg-reader', 'user_pass' => bin2hex(random_bytes(24)), 'role' => 'subscriber']);
$other = wp_insert_user(['user_login' => 'emg-other', 'user_pass' => bin2hex(random_bytes(24)), 'role' => 'author']);
$locale = getenv('EMG_TEST_LOCALE');
if ($locale) {
    update_user_meta(get_user_by('login', $user)->ID, 'locale', $locale);
}
$published = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Editorial fixture', 'post_content' => 'Public fixture. API_KEY: test-fixture-secret']);
$protected = wp_insert_post(['post_status' => 'publish', 'post_title' => 'Editorial fixture protected', 'post_password' => 'test-only-password']);
$private = wp_insert_post(['post_status' => 'private', 'post_title' => 'Private fixture']);
$foreignDraft = wp_insert_post(['post_status' => 'draft', 'post_title' => 'Foreign fixture', 'post_author' => $other]);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=', true);
$upload = wp_upload_bits('fixture.png', null, $png);
if ($upload['error']) {
    throw new RuntimeException($upload['error']);
}
$image = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Image fixture', 'post_author' => $recipient], $upload['file']);
$category = wp_insert_term('Editorial category', 'category')['term_id'];
set_transient('health-check-site-status-result', wp_json_encode(['good' => 7, 'recommended' => 1, 'critical' => 0]));
$site = get_current_blog_id();
$second = null;
if ($network) {
    $domain = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
    $second = wpmu_create_blog($domain, '/second/', 'Editorial Second', $recipient, ['public' => 1], 1);
    if (is_wp_error($second)) {
        throw new RuntimeException($second->get_error_message());
    }
    switch_to_blog($second);
    \EditorialMCPGate\Store::install();
    add_user_to_blog($second, $recipient, 'editor');
    $secondToken = \EditorialMCPGate\Store::issue('Multisite fixture', $recipient, ['wp_site_info'], false);
    restore_current_blog();
}
$negativeToken = \EditorialMCPGate\Store::issue('Scope fixture', $recipient, ['wp_create_draft', 'wp_site_info'], false);
$ownerToken = \EditorialMCPGate\Store::issue('Object fixture', $other, ['wp_get_content'], false);
$fixture = compact('recipient', 'subscriber', 'published', 'protected', 'private', 'foreignDraft', 'image', 'category', 'site', 'second', 'negativeToken', 'ownerToken');
$fixture['secondToken'] = $secondToken ?? null;
$fixture['endpoint'] = rest_url('editorial-mcp-gate/v1/mcp');
if ($network) {
    $fixture['secondEndpoint'] = get_rest_url($second, 'editorial-mcp-gate/v1/mcp');
}
file_put_contents($root . '/../fixtures.json', json_encode($fixture, JSON_THROW_ON_ERROR));
chmod($root . '/../fixtures.json', 0600);
