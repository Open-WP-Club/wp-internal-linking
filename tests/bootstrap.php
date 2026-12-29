<?php
/**
 * Stand-ins for the WordPress functions the plugin calls, so it can be tested
 * without a WordPress install. $wpdb is an in-memory SQLite database; calls
 * worth checking are recorded in $GLOBALS['wil'].
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

require __DIR__ . '/SqliteWpdb.php';

function wil_reset(): void
{
    $GLOBALS['wpdb'] = new SqliteWpdb();
    $GLOBALS['wil'] = array(
        'options' => array('internal_linking_blacklist' => array('this', 'that')),
        'scheduled' => array(),
        'queries' => array(),
        'permalinks' => array(),
        'search' => array(),
        'singular' => true,
        'current' => 0,
    );
}
wil_reset();

function add_action($hook, $callback, $priority = 10, $args = 1) { return true; }
function add_filter($hook, $callback, $priority = 10, $args = 1) { return true; }
function plugin_dir_path($file) { return dirname($file) . '/'; }
function get_option($name, $default = false)
{
    return array_key_exists($name, $GLOBALS['wil']['options']) ? $GLOBALS['wil']['options'][$name] : $default;
}
function update_option($name, $value, $autoload = null)
{
    $GLOBALS['wil']['options'][$name] = $value;
    return true;
}
function wp_next_scheduled($hook)
{
    return $GLOBALS['wil']['scheduled'][$hook] ?? false;
}
function wp_schedule_single_event($time, $hook)
{
    $GLOBALS['wil']['scheduled'][$hook] = $time;
    return true;
}
function is_singular($types = '') { return $GLOBALS['wil']['singular']; }
function in_the_loop() { return true; }
function is_main_query() { return true; }
function get_the_ID() { return $GLOBALS['wil']['current']; }
function get_permalink($id)
{
    $GLOBALS['wil']['permalinks'][] = $id;
    return 'https://example.test/?p=' . $id;
}
function esc_url($url) { return $url; }
function wp_is_post_revision($id) { return 900 === $id; }
function wp_is_post_autosave($id) { return 901 === $id; }
function get_post_type($id) { return 'post'; }

class WP_Post
{
    public $ID;
    public $post_type;
    public function __construct(int $id, string $type)
    {
        $this->ID = $id;
        $this->post_type = $type;
    }
}

/** Search: $GLOBALS['wil']['search'][word] => post IDs. */
class WP_Query
{
    public $posts = array();
    public function __construct(array $args)
    {
        $GLOBALS['wil']['queries'][] = $args;
        $this->posts = array_slice($GLOBALS['wil']['search'][$args['s'] ?? ''] ?? array(), 0, $args['posts_per_page']);
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/wp-internal-linking.php';
