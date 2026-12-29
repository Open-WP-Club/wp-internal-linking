<?php
/*
 * Plugin Name:             WordPress Internal Linking
 * Plugin URI:              https://github.com/Open-WP-Club/wp-internal-linking
 * Description:             A plugin to manage and analyze internal linking in WordPress
 * Version:                 0.1.0
 * Author:                  Gabriel Kanev
 * Author URI:              https://gkanev.com
 * License:                 GPL-2.0 License
 * Requires at least:       6.8
 * Requires PHP:            8.2
 * Tested up to:            7.1.4
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Don't allow direct access to the plugin file
if (!defined('ABSPATH')) {
    exit;
}

class Internal_Linking
{
    /** Option that holds the word => post IDs map used on the front end. */
    const MAP_OPTION = 'internal_linking_link_map';

    /** Cron event that rebuilds the map in the background. */
    const MAP_EVENT = 'internal_linking_build_link_map';

    /** Only the first this many words of each post are read, as before. */
    const WORDS_PER_POST = 100;

    /** Posts read from the database per query when collecting words. */
    const BATCH = 200;

    private $options;
    private $blacklist;
    private $blacklist_per_page = 20;

    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_plugin_pages'));
        add_action('admin_init', array($this, 'page_init'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_filter('the_content', array($this, 'add_internal_links'));
        add_action('wp_ajax_generate_content_relationship_map', array($this, 'generate_content_relationship_map'));
        add_action('wp_ajax_delete_content_relationship_map', array($this, 'delete_content_relationship_map'));
        add_action('wp_ajax_analyze_all_content', array($this, 'analyze_all_content'));
        add_action('wp_ajax_analyze_internal_links', array($this, 'analyze_internal_links'));
        add_action('wp_ajax_delete_internal_link_analysis', array($this, 'delete_internal_link_analysis'));
        add_action(self::MAP_EVENT, array($this, 'build_link_map'));
        add_action('admin_post_internal_linking_keep_data', array($this, 'save_keep_data'));

        $this->options = get_option('internal_linking_options');
        $this->blacklist = $this->get_blacklist();
        $this->add_ajax_handlers();
    }

    public function add_plugin_pages()
    {
        add_submenu_page(
            'tools.php',
            'Internal Linking',
            'Internal Linking',
            'manage_options',
            'internal-linking',
            array($this, 'create_main_page')
        );
    }

    public function create_main_page()
    {
?>
        <div class="wrap">
            <h1>Internal Linking</h1>
            <h2 class="nav-tab-wrapper">
                <a href="?page=internal-linking" class="nav-tab <?php echo ($_GET['page'] === 'internal-linking' && !isset($_GET['tab'])) ? 'nav-tab-active' : ''; ?>">Overview</a>
                <a href="?page=internal-linking&tab=word-usage" class="nav-tab <?php echo (isset($_GET['tab']) && $_GET['tab'] === 'word-usage') ? 'nav-tab-active' : ''; ?>">Word Usage</a>
                <a href="?page=internal-linking&tab=content-relationship-map" class="nav-tab <?php echo (isset($_GET['tab']) && $_GET['tab'] === 'content-relationship-map') ? 'nav-tab-active' : ''; ?>">Content Relationship Map</a>
                <a href="?page=internal-linking&tab=internal-link-analysis" class="nav-tab <?php echo (isset($_GET['tab']) && $_GET['tab'] === 'internal-link-analysis') ? 'nav-tab-active' : ''; ?>">Internal Link Analysis</a>
            </h2>
            <div class="internal-linking-content">
                <?php
                $tab = isset($_GET['tab']) ? $_GET['tab'] : '';
                switch ($tab) {
                    case 'word-usage':
                        $this->create_word_usage_page();
                        break;
                    case 'content-relationship-map':
                        $this->create_content_relationship_map_page();
                        break;
                    case 'internal-link-analysis':
                        $this->create_internal_link_analysis_page();
                        break;
                    default:
                        $this->create_overview_page();
                        break;
                }
                ?>
            </div>
        </div>
    <?php
    }

    public function create_overview_page()
    {
        // Get the stored analysis data
        $stored_analysis = get_option('internal_linking_analysis', array());

        // Calculate statistics
        $total_words = count($stored_analysis);
        $total_content_items = 0;
        $content_types = array();

        foreach ($stored_analysis as $word => $content_items) {
            $total_content_items += count($content_items);
            foreach ($content_items as $item) {
                if (!isset($content_types[$item['type']])) {
                    $content_types[$item['type']] = 0;
                }
                $content_types[$item['type']]++;
            }
        }

        // Get blacklist statistics
        $blacklist_count = count($this->blacklist);
    ?>
        <div class="internal-linking-section">
            <h3>Internal Linking Overview</h3>
            <p>Welcome to Internal Linking. Here are some statistics about your content:</p>
            <table class="internal-linking-table">
                <thead>
                    <tr>
                        <th>Metric</th>
                        <th>Value</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Total analyzed words</strong></td>
                        <td><?php echo absint($total_words); ?></td>
                    </tr>
                    <tr>
                        <td><strong>Total content items linked</strong></td>
                        <td><?php echo absint($total_content_items); ?></td>
                    </tr>
                    <?php foreach ($content_types as $type => $count): ?>
                        <tr>
                            <td><strong><?php echo esc_html(ucfirst($type) . 's linked'); ?></strong></td>
                            <td><?php echo absint($count); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Blacklisted words</strong></td>
                        <td><?php echo absint($blacklist_count); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="internal-linking-section">
            <h3>Manage Blacklist</h3>
            <div id="blacklist-manager">
                <button id="toggle-blacklist" class="button">Show/Hide Blacklist</button>
                <div id="blacklist-content" style="display: none;">
                    <input type="text" id="search-blacklist" placeholder="Search blacklist">
                    <div id="blacklist-words">
                        <?php $this->display_blacklist(); ?>
                    </div>
                    <div id="blacklist-pagination">
                        <?php $this->display_blacklist_pagination(); ?>
                    </div>
                </div>
                <div id="add-to-blacklist">
                    <input type="text" id="new-blacklist-word" placeholder="Add new word">
                    <button id="add-blacklist-word" class="button">Add to Blacklist</button>
                </div>
            </div>

            <h3><?php esc_html_e('Uninstall', 'wp-internal-linking'); ?></h3>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="internal_linking_keep_data">
                <?php wp_nonce_field('internal_linking_keep_data'); ?>
                <label>
                    <input type="checkbox" name="internal_linking_keep_data" value="yes" <?php checked('yes', get_option('internal_linking_keep_data')); ?>>
                    <?php esc_html_e('Keep data when the plugin is deleted', 'wp-internal-linking'); ?>
                </label>
                <p class="description"><?php esc_html_e('When unticked, deleting the plugin from the Plugins screen also removes its settings and data.', 'wp-internal-linking'); ?></p>
                <p><button type="submit" class="button"><?php esc_html_e('Save', 'wp-internal-linking'); ?></button></p>
            </form>
        </div>
    <?php
    }

    public function save_keep_data()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_admin_referer('internal_linking_keep_data');
        update_option('internal_linking_keep_data', isset($_POST['internal_linking_keep_data']) ? 'yes' : 'no', false);
        wp_safe_redirect(wp_get_referer() ?: admin_url('tools.php?page=internal-linking'));
        exit;
    }

    public function create_word_usage_page()
    {
    ?>
        <div class="internal-linking-section">
            <h3>Word Usage Analysis</h3>
            <p>Analyze your content to see how words are used across your site.</p>
            <button id="analyze-all-content" class="button button-primary">Analyze All Content</button>
            <div id="analysis-results" style="margin-top: 20px;">
                <?php
                $stored_analysis = get_option('internal_linking_analysis');
                if ($stored_analysis) {
                    echo wp_kses_post($this->generate_analysis_table($stored_analysis));
                } else {
                    echo '<p>No analysis data available. Click the button above to start the analysis.</p>';
                }
                ?>
            </div>
        </div>
    <?php
    }

    public function create_content_relationship_map_page()
    {
        $saved_diagram = get_option('internal_linking_diagram');
    ?>
        <div class="internal-linking-section">
            <h3>Content Relationship Map</h3>
            <p>Generate a visual representation of relationships between your content based on common keywords.</p>
            <div id="content-relationship-map" data-saved-diagram="<?php echo esc_attr($saved_diagram ? 'true' : 'false'); ?>"></div>
            <div class="button-group">
                <button id="generate-diagram" class="button button-primary">Generate Map</button>
                <button id="delete-diagram" class="button" <?php echo $saved_diagram ? '' : 'style="display:none;"'; ?>>Delete Map</button>
                <button id="download-diagram" class="button" <?php echo $saved_diagram ? '' : 'style="display:none;"'; ?>>Download as PNG</button>
                <button id="download-svg" class="button" <?php echo $saved_diagram ? '' : 'style="display:none;"'; ?>>Download as SVG</button>
            </div>
        </div>
    <?php
    }

    public function create_internal_link_analysis_page()
    {
        $saved_analysis = get_option('internal_linking_analysis_diagram');
    ?>
        <div class="internal-linking-section">
            <h3>Internal Link Analysis</h3>
            <p>Analyze existing internal links in your posts, pages, and other content types.</p>
            <div id="internal-link-analysis-results" data-saved-analysis="<?php echo esc_attr($saved_analysis ? 'true' : 'false'); ?>"></div>
            <div class="button-group">
                <button id="analyze-internal-links" class="button button-primary"><?php echo $saved_analysis ? 'Update Analysis' : 'Analyze Internal Links'; ?></button>
                <button id="delete-internal-link-analysis" class="button" <?php echo $saved_analysis ? '' : 'style="display:none;"'; ?>>Delete Analysis</button>
                <button id="download-internal-link-analysis" class="button" <?php echo $saved_analysis ? '' : 'style="display:none;"'; ?>>Download as PNG</button>
                <button id="download-internal-link-analysis-svg" class="button" <?php echo $saved_analysis ? '' : 'style="display:none;"'; ?>>Download as SVG</button>
            </div>
        </div>
<?php
    }

    public function page_init()
    {
        register_setting(
            'internal_linking_option_group',
            'internal_linking_options',
            array($this, 'sanitize')
        );
    }

    public function sanitize($input)
    {
        return $input;
    }

    public function enqueue_admin_scripts($hook)
    {
        if ($hook == 'tools_page_internal-linking') {
            wp_enqueue_style('internal-linking-admin-styles', plugins_url('css/style.css', __FILE__), array(), '0.1.0');
            wp_enqueue_script('mermaid', 'https://cdn.jsdelivr.net/npm/mermaid/dist/mermaid.min.js', array(), '8.13.10', true);
            wp_enqueue_script('file-saver', 'https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.0/FileSaver.min.js', array(), '2.0.0', true);
            wp_enqueue_script('internal-linking-admin', plugins_url('js/admin.js', __FILE__), array('jquery'), '0.1.0', true);
            wp_enqueue_script('internal-linking-diagram', plugins_url('js/diagram.js', __FILE__), array('jquery', 'mermaid', 'file-saver', 'internal-linking-admin'), '0.1.0', true);
            wp_localize_script('internal-linking-admin', 'ailAjax', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('internal_linking'),
                'savedDiagram' => get_option('internal_linking_diagram', ''),
                'savedInternalLinkAnalysis' => get_option('internal_linking_analysis_diagram', '')
            ));
        }
    }

    /**
     * The blacklist is kept in an option. blacklist.php only holds the
     * defaults: words added to that file were lost with every plugin update.
     */
    private function get_blacklist()
    {
        $saved = get_option('internal_linking_blacklist');
        if (is_array($saved)) {
            return array_values(array_filter(array_map('strval', $saved), 'strlen'));
        }

        $blacklist_file = plugin_dir_path(__FILE__) . 'blacklist.php';
        if (file_exists($blacklist_file)) {
            $defaults = include $blacklist_file;
            return is_array($defaults) ? array_values($defaults) : array();
        }
        return array();
    }

    private function display_blacklist()
    {
        $page = isset($_GET['blacklist_page']) ? intval($_GET['blacklist_page']) : 1;
        $search = isset($_GET['blacklist_search']) ? sanitize_text_field($_GET['blacklist_search']) : '';

        $filtered_blacklist = array_filter($this->blacklist, function ($word) use ($search) {
            return empty($search) || stripos($word, $search) !== false;
        });

        $total_items = count($filtered_blacklist);
        $total_pages = ceil($total_items / $this->blacklist_per_page);
        $page = max(1, min($page, $total_pages));

        $start = ($page - 1) * $this->blacklist_per_page;
        $displayed_items = array_slice($filtered_blacklist, $start, $this->blacklist_per_page);

        echo '<ul class="blacklist-words">';
        foreach ($displayed_items as $word) {
            echo '<li>';
            echo esc_html($word);
            echo ' <button class="remove-blacklist-word button-link" data-word="' . esc_attr($word) . '">Remove</button>';
            echo '</li>';
        }
        echo '</ul>';
    }

    private function display_blacklist_pagination()
    {
        $page = isset($_GET['blacklist_page']) ? intval($_GET['blacklist_page']) : 1;
        $search = isset($_GET['blacklist_search']) ? sanitize_text_field($_GET['blacklist_search']) : '';

        $filtered_blacklist = array_filter($this->blacklist, function ($word) use ($search) {
            return empty($search) || stripos($word, $search) !== false;
        });

        $total_items = count($filtered_blacklist);
        $total_pages = ceil($total_items / $this->blacklist_per_page);

        if ($total_pages > 1) {
            echo '<div class="tablenav-pages">';
            echo wp_kses_post(paginate_links(array(
                'base' => add_query_arg('blacklist_page', '%#%'),
                'format' => '',
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
                'total' => $total_pages,
                'current' => $page,
                'add_args' => array('blacklist_search' => $search)
            )));
            echo '</div>';
        }
    }

    /**
     * Distinct words used in published posts and pages, for linking.
     *
     * Reads the posts in batches and splits them in PHP. It used to be one
     * SQL query that cross-joined every post with a table of 100 numbers.
     *
     * @return string[]
     */
    public function get_all_words()
    {
        global $wpdb;

        $words = array();
        $after = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts}
                WHERE post_type IN ('post', 'page') AND post_status = 'publish' AND ID > %d
                ORDER BY ID ASC LIMIT %d",
                $after,
                self::BATCH
            ));
            foreach ($rows as $row) {
                $after = (int) $row->ID;
                foreach (self::words_in_content((string) $row->post_content, $this->blacklist) as $word) {
                    $words[$word] = true;
                }
            }
        } while (count($rows) === self::BATCH);

        $words = array_keys($words);
        sort($words, SORT_STRING);
        return $words;
    }

    /**
     * The words of one post that can become links: from its first 100
     * space-separated words, after commas, full stops and exclamation marks
     * become spaces, the lowercase ones longer than three letters, made only
     * of a-z, that are not blacklisted. Whole words only: 'the' in the
     * blacklist does not drop "there".
     *
     * @param string[] $blacklist
     * @return string[]
     */
    public static function words_in_content($content, array $blacklist)
    {
        $blocked = array();
        foreach ($blacklist as $word) {
            $blocked[strtolower((string) $word)] = true;
        }

        $text = str_replace(array(',', '.', '!'), ' ', strtolower($content));
        $words = array();
        foreach (array_slice(explode(' ', $text), 0, self::WORDS_PER_POST) as $word) {
            if (strlen($word) > 3 && preg_match('/^[a-z]+$/', $word) && !isset($blocked[$word])) {
                $words[$word] = true;
            }
        }
        return array_keys($words);
    }

    private function find_content_for_word($word)
    {
        $args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            's' => $word,
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        );

        $query = new WP_Query($args);
        $content = array();

        foreach ($query->posts as $post) {
            $content[] = array(
                'id' => $post->ID,
                'title' => $post->post_title,
                'url' => get_permalink($post->ID),
                'type' => $post->post_type
            );
        }

        // Add categories
        $categories = get_categories(array('hide_empty' => false, 'name__like' => $word));
        foreach ($categories as $category) {
            $content[] = array(
                'id' => $category->term_id,
                'title' => $category->name,
                'url' => get_category_link($category->term_id),
                'type' => 'category'
            );
        }

        // Add tags
        $tags = get_tags(array('hide_empty' => false, 'name__like' => $word));
        foreach ($tags as $tag) {
            $content[] = array(
                'id' => $tag->term_id,
                'title' => $tag->name,
                'url' => get_tag_link($tag->term_id),
                'type' => 'tag'
            );
        }

        return $content;
    }

    public function analyze_all_content()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $words = $this->get_all_words();
        $word_usage = array();

        foreach ($words as $word) {
            $content = $this->find_content_for_word($word);
            if (!empty($content)) {
                $word_usage[$word] = $content;
            }
        }

        update_option('internal_linking_analysis', $word_usage, false);
        self::flush_link_map();

        $table_html = $this->generate_analysis_table($word_usage);
        wp_send_json_success($table_html);
    }

    private function generate_analysis_table($word_usage)
    {
        $html = '<table class="internal-linking-table">';
        $html .= '<thead><tr><th>Word</th><th>Content</th></tr></thead><tbody>';

        foreach ($word_usage as $word => $content_items) {
            $html .= '<tr><td>' . esc_html($word) . '</td><td>';
            foreach ($content_items as $item) {
                $html .= '<a href="' . esc_url($item['url']) . '">' . esc_html($item['title']) . '</a> (' . esc_html($item['type']) . ')<br>';
            }
            $html .= '</td></tr>';
        }

        $html .= '</tbody></table>';
        return $html;
    }

    public function add_internal_links($content)
    {
        if (!is_singular(array('post', 'page')) || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        $current_id = get_the_ID();
        $map = $this->get_link_map();
        if (!$map || '' === trim($content)) {
            return $content;
        }

        // Only plain text is linked: never inside a tag, an attribute or an
        // element where a link does not belong. Running the replacement on the
        // whole HTML put links inside href and src attributes.
        $skip_tags = array('a', 'script', 'style', 'code', 'pre', 'textarea', 'button', 'select', 'option', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'figcaption');
        $parts = preg_split('/(<!--.*?-->|<[^>]+>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $open = array();
        $linked = array();

        foreach ($parts as $i => $part) {
            if ('' === $part) {
                continue;
            }
            if ('<' === $part[0]) {
                if (preg_match('#^<(/?)([a-z0-9]+)#i', $part, $m)) {
                    $tag = strtolower($m[2]);
                    if (in_array($tag, $skip_tags, true)) {
                        if ('/' === $m[1]) {
                            $open[$tag] = max(0, ($open[$tag] ?? 0) - 1);
                        } elseif (!preg_match('#/>$#', $part)) {
                            $open[$tag] = ($open[$tag] ?? 0) + 1;
                        }
                    }
                }
                continue;
            }
            if (array_sum($open) > 0) {
                continue;
            }

            // Text pieces stay strings; links already added become arrays, so
            // no later word is matched inside them.
            $segments = array($part);
            foreach ($map as $word => $targets) {
                if (isset($linked[$word])) {
                    continue;
                }
                $pattern = '/\\b(' . preg_quote($word, '/') . ')\\b/iu';
                foreach ($segments as $k => $segment) {
                    if (!is_string($segment) || !preg_match($pattern, $segment, $m, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }
                    // The permalink is looked up only for a word that occurs.
                    $url = self::target_url($targets, $current_id);
                    if (!$url) {
                        break;
                    }
                    $start = $m[1][1];
                    array_splice($segments, $k, 1, array(
                        substr($segment, 0, $start),
                        array('<a href="' . esc_url($url) . '">' . $m[1][0] . '</a>'),
                        substr($segment, $start + strlen($m[1][0])),
                    ));
                    $linked[$word] = true;
                    break;
                }
            }
            $parts[$i] = implode('', array_map(function ($segment) {
                return is_array($segment) ? $segment[0] : $segment;
            }, $segments));
        }

        return implode('', $parts);
    }

    /**
     * Permalink of the first target that is not the current post.
     */
    private static function target_url($targets, $current_id)
    {
        foreach ((array) $targets as $candidate) {
            // Never link a post to itself.
            if ((int) $candidate !== (int) $current_id) {
                return get_permalink((int) $candidate) ?: '';
            }
        }
        return '';
    }

    /**
     * Word => post IDs to link to.
     *
     * The map is built by a background cron event, never while a visitor
     * waits: building it runs one search for every word on the site. Until
     * the first build has run, posts are shown without the extra links.
     *
     * @return array<string, int[]>
     */
    private function get_link_map()
    {
        $map = get_option(self::MAP_OPTION, null);
        if (is_array($map)) {
            return $map;
        }

        self::schedule_build();
        return array();
    }

    /**
     * Build the word => post IDs map and store it. Runs from cron.
     */
    public function build_link_map()
    {
        $map = array();
        foreach ($this->get_all_words() as $word) {
            $query = new WP_Query(array(
                'post_type' => array('post', 'page'),
                'post_status' => 'publish',
                'posts_per_page' => 2,
                's' => $word,
                'orderby' => 'relevance',
                'fields' => 'ids',
                'no_found_rows' => true,
            ));
            if ($query->posts) {
                $map[$word] = array_map('intval', $query->posts);
            }
        }

        update_option(self::MAP_OPTION, $map, false);
        return $map;
    }

    /**
     * Rebuild the map in the background, about a minute from now, so a burst
     * of edits leads to one rebuild. The current map stays in use meanwhile.
     */
    public static function schedule_build()
    {
        if (!wp_next_scheduled(self::MAP_EVENT)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::MAP_EVENT);
        }
    }

    public static function flush_link_map()
    {
        self::schedule_build();
    }

    /**
     * Rebuild after a post or page changes; not for revisions, autosaves or
     * other post types, which do not change the map.
     *
     * @param int          $post_id
     * @param WP_Post|null $post
     */
    public static function content_changed($post_id, $post = null)
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        $type = $post instanceof WP_Post ? $post->post_type : get_post_type($post_id);
        if (in_array($type, array('post', 'page'), true)) {
            self::schedule_build();
        }
    }

    public function generate_content_relationship_map()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $words = $this->get_all_words();
        $diagram = "graph TD\n";

        $word_nodes = array();
        $content_nodes = array();
        $connections = array();

        foreach ($words as $word) {
            $content_items = $this->find_content_for_word($word);
            if (!empty($content_items)) {
                $word_node = 'word_' . md5($word);
                if (!in_array($word_node, $word_nodes)) {
                    $escaped_word = $this->escape_mermaid_label($word);
                    if (!empty($escaped_word)) {
                        $diagram .= "    {$word_node}[\"{$escaped_word}\"]\n";
                        $word_nodes[] = $word_node;
                    }
                }

                foreach ($content_items as $item) {
                    $content_node = 'content_' . $item['type'] . '_' . $item['id'];
                    if (!in_array($content_node, $content_nodes)) {
                        $escaped_title = $this->escape_mermaid_label($item['title']);
                        if (!empty($escaped_title)) {
                            $diagram .= "    {$content_node}[\"{$escaped_title}\"]\n";
                            $content_nodes[] = $content_node;
                            $connections[] = "    {$content_node} --- {$word_node}\n";
                        }
                    }
                }
            }
        }

        $diagram .= implode("", array_unique($connections));

        // Save the generated diagram
        update_option('internal_linking_diagram', $diagram);

        wp_send_json_success($diagram);
    }

    public function delete_content_relationship_map()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        delete_option('internal_linking_diagram');
        wp_send_json_success();
    }

    public function analyze_internal_links()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $link_data = array();
        $site_url = get_site_url();
        $page = 1;
        do {
            // One batch at a time: loading every post at once ran out of memory on big sites.
            $query = new WP_Query(array(
                'post_type' => array('post', 'page'),
                'post_status' => 'publish',
                'posts_per_page' => self::BATCH,
                'paged' => $page++,
                'orderby' => 'ID',
                'order' => 'ASC',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ));

            foreach ($query->posts as $post) {
                preg_match_all('/<a\s[^>]*href=([\'"])(.*?)\1[^>]*>(.*?)<\/a>/i', $post->post_content, $matches);

                foreach ($matches[2] as $index => $url) {
                    if (strpos($url, $site_url) !== false) {
                        $target_post_id = url_to_postid($url);
                        if ($target_post_id) {
                            $link_data[] = array(
                                'source' => $post->ID,
                                'source_title' => get_the_title($post),
                                'target' => $target_post_id,
                                'target_title' => get_the_title($target_post_id),
                                'link_text' => wp_strip_all_tags($matches[3][$index])
                            );
                        }
                    }
                }
            }
        } while (count($query->posts) === self::BATCH);

        $diagram = $this->generate_internal_link_diagram($link_data);
        update_option('internal_linking_analysis_diagram', $diagram);
        wp_send_json_success($diagram);
    }

    public function delete_internal_link_analysis()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        delete_option('internal_linking_analysis_diagram');
        wp_send_json_success();
    }

    private function generate_internal_link_diagram($link_data)
    {
        $diagram = "graph TD\n";
        $nodes = array();
        $connections = array();

        foreach ($link_data as $link) {
            $source_node = 'post_' . $link['source'];
            $target_node = 'post_' . $link['target'];

            if (!in_array($source_node, $nodes)) {
                $escaped_source_title = $this->escape_mermaid_label($link['source_title']);
                $diagram .= "    {$source_node}[\"{$escaped_source_title}\"]\n";
                $nodes[] = $source_node;
            }

            if (!in_array($target_node, $nodes)) {
                $escaped_target_title = $this->escape_mermaid_label($link['target_title']);
                $diagram .= "    {$target_node}[\"{$escaped_target_title}\"]\n";
                $nodes[] = $target_node;
            }

            $escaped_link_text = $this->escape_mermaid_label($link['link_text']);
            $connections[] = "    {$source_node} -->|{$escaped_link_text}| {$target_node}\n";
        }

        $diagram .= implode("", array_unique($connections));

        return $diagram;
    }

    private function escape_mermaid_label($text)
    {
        // Remove HTML entities
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Remove any characters that might interfere with Mermaid syntax
        $text = preg_replace('/[\\\\\'\"]/u', '', $text);
        // Limit length to prevent overly long labels
        $text = mb_substr($text, 0, 30);
        if (mb_strlen($text) >= 30) {
            $text .= '...';
        }
        // Ensure the label is not empty
        return !empty($text) ? $text : 'Unnamed';
    }

    public function add_ajax_handlers()
    {
        add_action('wp_ajax_add_blacklist_word', array($this, 'ajax_add_blacklist_word'));
        add_action('wp_ajax_remove_blacklist_word', array($this, 'ajax_remove_blacklist_word'));
        add_action('wp_ajax_search_blacklist', array($this, 'ajax_search_blacklist'));
    }

    public function ajax_add_blacklist_word()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $word = isset($_POST['word']) ? strtolower(sanitize_text_field(wp_unslash($_POST['word']))) : '';
        if ('' === $word) {
            wp_send_json_error('Empty word');
        }
        if (!in_array($word, $this->blacklist)) {
            $this->blacklist[] = $word;
            $this->update_blacklist();
            wp_send_json_success();
        } else {
            wp_send_json_error('Word already in blacklist');
        }
    }

    public function ajax_remove_blacklist_word()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $word = isset($_POST['word']) ? sanitize_text_field(wp_unslash($_POST['word'])) : '';
        $key = array_search($word, $this->blacklist);
        if ($key !== false) {
            unset($this->blacklist[$key]);
            $this->update_blacklist();
            wp_send_json_success();
        } else {
            wp_send_json_error('Word not found in blacklist');
        }
    }

    public function ajax_search_blacklist()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }
        check_ajax_referer('internal_linking');

        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $page = isset($_POST['page']) ? intval($_POST['page']) : 1;

        $filtered_blacklist = array_filter($this->blacklist, function ($word) use ($search) {
            return empty($search) || stripos($word, $search) !== false;
        });

        $total_items = count($filtered_blacklist);
        $total_pages = ceil($total_items / $this->blacklist_per_page);
        $page = max(1, min($page, $total_pages));

        $start = ($page - 1) * $this->blacklist_per_page;
        $displayed_items = array_slice($filtered_blacklist, $start, $this->blacklist_per_page);

        ob_start();
        echo '<ul class="blacklist-words">';
        foreach ($displayed_items as $word) {
            echo '<li>';
            echo esc_html($word);
            echo ' <button class="remove-blacklist-word button-link" data-word="' . esc_attr($word) . '">Remove</button>';
            echo '</li>';
        }
        echo '</ul>';
        $blacklist_html = ob_get_clean();

        ob_start();
        $this->display_blacklist_pagination();
        $pagination_html = ob_get_clean();

        wp_send_json_success(array(
            'blacklist_html' => $blacklist_html,
            'pagination_html' => $pagination_html
        ));
    }

    private function update_blacklist()
    {
        update_option('internal_linking_blacklist', array_values($this->blacklist), false);
        self::flush_link_map();
    }
}

// Instantiate the class
function run_internal_linking()
{
    $plugin = new Internal_Linking();
}

// Hook to WordPress init action
add_action('init', 'run_internal_linking');

// Rebuild the link map when posts or pages change.
add_action('save_post', array('Internal_Linking', 'content_changed'), 10, 2);
add_action('deleted_post', array('Internal_Linking', 'content_changed'), 10, 2);
