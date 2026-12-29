<?php

use PHPUnit\Framework\TestCase;

final class LinkMapTest extends TestCase
{
    protected function setUp(): void
    {
        wil_reset();
    }

    public function test_words_in_content(): void
    {
        $words = Internal_Linking::words_in_content(
            'Garden tools, GARDEN plants. Water! the there thing x2 café rose-bush line' . "\n" . 'break',
            array('the', 'thing')
        );

        // Lowercased, deduplicated; 'there' survives the 'the' blacklist entry;
        // short, non a-z and blacklisted words are left out; a newline does not split.
        $this->assertSame(array('garden', 'tools', 'plants', 'water', 'there'), $words);
    }

    public function test_only_the_first_hundred_words_are_read(): void
    {
        $content = str_repeat('word ', 99) . 'hundred later';

        $this->assertSame(array('word', 'hundred'), Internal_Linking::words_in_content($content, array()));
    }

    public function test_words_are_collected_from_published_posts_in_batches(): void
    {
        global $wpdb;
        for ($i = 1; $i <= 450; $i++) {
            $wpdb->insert('wp_posts', array('post_type' => 'post', 'post_status' => 'publish', 'post_content' => 'word' . $this->letters($i)));
        }
        $wpdb->insert('wp_posts', array('post_type' => 'post', 'post_status' => 'draft', 'post_content' => 'drafted'));
        $wpdb->insert('wp_posts', array('post_type' => 'product', 'post_status' => 'publish', 'post_content' => 'product'));
        $wpdb->insert('wp_posts', array('post_type' => 'page', 'post_status' => 'publish', 'post_content' => 'Pages and This'));

        $words = (new Internal_Linking())->get_all_words();

        $this->assertCount(451, $words);
        $this->assertContains('pages', $words);
        $this->assertNotContains('drafted', $words);
        $this->assertNotContains('product', $words);
        $this->assertNotContains('this', $words, 'blacklisted');
        $this->assertSame($words, array_values(array_unique($words)));
        $sorted = $words;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $words);
        $this->assertCount(3, $wpdb->queries, '451 posts, 200 at a time');
    }

    public function test_a_visitor_never_waits_for_the_map_to_be_built(): void
    {
        $plugin = new Internal_Linking();

        $html = $plugin->add_internal_links('<p>Garden tools</p>');
        $plugin->add_internal_links('<p>Garden tools</p>');

        $this->assertSame('<p>Garden tools</p>', $html);
        $this->assertSame(array(), $GLOBALS['wil']['queries'], 'no search ran during the request');
        $this->assertArrayHasKey(Internal_Linking::MAP_EVENT, $GLOBALS['wil']['scheduled']);
        $this->assertCount(1, $GLOBALS['wil']['scheduled']);
    }

    public function test_the_built_map_links_plain_text_once_and_never_to_itself(): void
    {
        global $wpdb;
        $wpdb->insert('wp_posts', array('post_type' => 'post', 'post_status' => 'publish', 'post_content' => 'garden tools water'));
        $GLOBALS['wil']['search'] = array('garden' => array(3, 4, 5), 'tools' => array(7), 'water' => array(3));
        $GLOBALS['wil']['current'] = 3;

        $plugin = new Internal_Linking();
        $map = $plugin->build_link_map();
        $this->assertSame(array('garden' => array(3, 4), 'tools' => array(7), 'water' => array(3)), $map);
        $this->assertSame($map, $GLOBALS['wil']['options'][Internal_Linking::MAP_OPTION]);

        $html = $plugin->add_internal_links('<h2>Garden</h2><p>The garden, a <a href="/x">tools</a> list and garden tools.</p>');

        $this->assertSame(
            '<h2>Garden</h2><p>The <a href="https://example.test/?p=4">garden</a>, a <a href="/x">tools</a> list and garden <a href="https://example.test/?p=7">tools</a>.</p>',
            $html
        );
        // 'water' only links to the current post, and does not occur: no permalink lookups for it.
        $this->assertSame(array(4, 7), $GLOBALS['wil']['permalinks']);
    }

    public function test_only_post_and_page_changes_rebuild_the_map(): void
    {
        Internal_Linking::content_changed(900, new WP_Post(900, 'post'));
        Internal_Linking::content_changed(901, new WP_Post(901, 'post'));
        Internal_Linking::content_changed(10, new WP_Post(10, 'attachment'));
        $this->assertSame(array(), $GLOBALS['wil']['scheduled']);

        Internal_Linking::content_changed(11, new WP_Post(11, 'page'));
        $this->assertArrayHasKey(Internal_Linking::MAP_EVENT, $GLOBALS['wil']['scheduled']);
    }

    private function letters(int $n): string
    {
        $s = '';
        do {
            $s .= chr(97 + $n % 26);
            $n = intdiv($n, 26);
        } while ($n > 0);
        return $s;
    }
}
