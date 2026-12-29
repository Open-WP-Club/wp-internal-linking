<?php
/**
 * A small stand-in for $wpdb backed by an in-memory SQLite database, so the
 * plugin's SQL runs against real rows in the tests without a MySQL server.
 */
final class SqliteWpdb
{
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $comments = 'wp_comments';
    public array $queries = [];
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_date_gmt TEXT, post_title TEXT, post_content TEXT)');
        $this->pdo->exec('CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT)');
        $this->pdo->exec('CREATE TABLE wp_wc_orders (id INTEGER PRIMARY KEY, type TEXT, status TEXT, total_amount NUMERIC, date_created_gmt TEXT)');
        $this->pdo->exec('CREATE TABLE wp_wc_order_operational_data (id INTEGER PRIMARY KEY, order_id INTEGER, created_via TEXT)');
        $this->pdo->exec('CREATE TABLE wp_woocommerce_order_items (order_item_id INTEGER PRIMARY KEY, order_item_name TEXT, order_item_type TEXT, order_id INTEGER)');
        $this->pdo->exec('CREATE TABLE wp_woocommerce_order_itemmeta (meta_id INTEGER PRIMARY KEY, order_item_id INTEGER, meta_key TEXT, meta_value TEXT)');
    }

    /** Insert a row: insert('wp_posts', ['ID' => 1, ...]). Returns the row id. */
    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $stmt = $this->pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
        $stmt->execute(array_values($row));
        return (int) $this->pdo->lastInsertId();
    }

    public function prepare($query, ...$args)
    {
        if (isset($args[0]) && is_array($args[0])) {
            $args = $args[0];
        }
        $i = 0;
        return preg_replace_callback('/%[sdf]/', function ($m) use (&$i, $args) {
            $v = $args[$i++];
            return match ($m[0]) {
                '%d' => (string) (int) $v,
                '%f' => (string) (float) $v,
                default => $this->pdo->quote((string) $v),
            };
        }, $query);
    }

    public function esc_like($text)
    {
        return addcslashes($text, '_%\\');
    }

    public function get_var($query)
    {
        $row = $this->run($query)->fetch(PDO::FETCH_NUM);
        return $row ? $row[0] : null;
    }

    public function get_col($query)
    {
        return $this->run($query)->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    public function get_results($query, $output = 'OBJECT')
    {
        $rows = $this->run($query)->fetchAll(PDO::FETCH_ASSOC);
        return $output === 'ARRAY_A' ? $rows : array_map(static fn($r) => (object) $r, $rows);
    }

    private function run(string $query): PDOStatement
    {
        $this->queries[] = $query;
        return $this->pdo->query($query);
    }
}
