<?php

/**
 * Plugin Name: Unattached Media Manager
 * Plugin URI: https://wordpress.org/plugins/unattached-media-manager/
 * Description: Fix the WordPress Unattached media filter. Automatically attach used media files to their posts so you can safely clean up your library.
 * Version: 1.4.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Sungraiz Faryad
 * Author URI:
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: unattached-media-manager
 * Domain Path: /languages
 *
 * @package UnattachedMediaManager
 */

// Prevent direct access
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Default allow-list of post types to scan.
 *
 * Returns every registered post type that is publicly queryable, minus
 * attachments themselves. Built-in post types (post, page) are included so
 * upgrades preserve historical behavior. Custom post types added later require
 * an explicit opt-in via the Settings page.
 *
 * @return string[]
 */
function unmam_default_scan_post_types()
{
    return unmam_get_scannable_post_type_candidates();
}

/**
 * Core post types that hold theme design saved through WordPress itself: Additional CSS,
 * Site Editor templates and parts, and Site Editor styles.
 *
 * Kept as a plain function rather than a class constant because the activation hook builds
 * the default settings before the plugin's classes are loaded.
 *
 * @return string[]
 */
function unmam_design_post_types()
{
    return array('custom_css', 'wp_template', 'wp_template_part', 'wp_global_styles');
}

/**
 * Post types that may be offered for scanning.
 *
 * Filtering on public => true alone missed two important groups. Builder template types
 * (Bricks and similar) register with public => false but show_ui => true, and so do
 * reusable blocks (wp_block), which routinely hold images. Anything excluded here can
 * never be scanned and its media is reported unused, so the list errs on the side of
 * including a type rather than leaving it out.
 *
 * @return string[] Post type slugs.
 */
function unmam_get_scannable_post_type_candidates()
{
    // The design types are neither public nor show_ui, so the two queries never see them.
    // post_type_exists() because 5.8 has no template parts or global styles.
    $types = array_unique(array_merge(
        get_post_types(array('public' => true), 'names'),
        get_post_types(array('show_ui' => true), 'names'),
        array_filter(unmam_design_post_types(), 'post_type_exists')
    ));

    // Attachments are the media itself, not a place media is referenced from. The rest
    // hold no user content: revisions duplicate their parent, and the others are internal
    // bookkeeping that would only add scan time.
    $excluded = array(
        'attachment',
        'revision',
        'nav_menu_item',
        'oembed_cache',
        'customize_changeset',
        'user_request',
    );

    /**
     * Filter the post types the plugin will consider scanning at all.
     *
     * @since 1.2.0
     * @param string[] $types Candidate post type slugs.
     */
    return array_values(apply_filters('unmam_scannable_post_types', array_diff($types, $excluded)));
}

/**
 * Taxonomies that may be offered for scanning.
 *
 * Same union-of-two-queries shape as unmam_get_scannable_post_type_candidates(): public
 * taxonomies plus anything with an admin UI, since a custom taxonomy can hold term meta
 * without being public. post_format has no meta UI and never holds media; link_category
 * belongs to the legacy Links manager and holds none either.
 *
 * @return string[] Taxonomy slugs.
 */
function unmam_get_scannable_taxonomy_candidates()
{
    $taxonomies = array_unique(array_merge(
        get_taxonomies(array('public' => true), 'names'),
        get_taxonomies(array('show_ui' => true), 'names')
    ));

    $excluded = array(
        'post_format',
        'link_category',
    );

    /**
     * Filter the taxonomies the plugin will consider scanning at all.
     *
     * @since 1.3.0
     * @param string[] $taxonomies Candidate taxonomy slugs.
     */
    return array_values(apply_filters('unmam_scannable_taxonomies', array_diff($taxonomies, $excluded)));
}

// Plugin constants
define('UNMAM_VERSION', '1.4.1');
define('UNMAM_PLUGIN_FILE', __FILE__);
define('UNMAM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('UNMAM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('UNMAM_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Register activation hook early (before class instantiation)
/**
 * Settings a fresh install starts with. Missing keys in a stored record fall back to these.
 *
 * @return array
 */
function unmam_default_settings()
{
    return array(
        'batch_size'           => 50,
        'auto_attach'          => false, // Disabled by default - use manual "Attach All" button instead
        'scan_post_content'    => true,
        'scan_featured_images' => true,
        'scan_acf_fields'      => true,
        'scan_gutenberg'       => true,
        'scan_widgets'         => true,
        'scan_options'         => true,
        'excluded_post_types'  => array('revision', 'nav_menu_item'), // Legacy: kept for backward compat; superseded by scan_post_types
        'scan_post_types'      => unmam_default_scan_post_types(),
        'scan_custom_tables'   => array(), // List of array('table','column') the admin opted into. Empty = feature off.
        'scan_files'           => true,
        'resource_mode'        => 'auto', // auto, low, high
        'processing_mode'      => null,   // null = not set (show first-time popup), 'frontend' or 'background'
    );
}

register_activation_hook(__FILE__, 'unmam_activate_plugin');
register_deactivation_hook(__FILE__, 'unmam_deactivate_plugin');
add_action('plugins_loaded', 'unmam_maybe_setup_site');
add_filter('wpmu_drop_tables', 'unmam_drop_site_tables', 10, 2);

/**
 * Plugin activation callback
 *
 * Network activation runs this on one site only. The others set themselves up on
 * their first request, in unmam_maybe_setup_site().
 */
function unmam_activate_plugin()
{
    require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-history.php';
    require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-database.php';
    UNMAM_Database::create_tables();

    // Schedule background scan
    if (! wp_next_scheduled('unmam_background_scan')) {
        wp_schedule_event(time(), 'hourly', 'unmam_background_scan');
    }

    // Set default options. A record can already be here without the scan switches (an
    // uninstall that raced a request used to leave one), so fill gaps rather than skip it.
    $defaults = unmam_default_settings();
    $current  = get_option('unmam_settings');
    if (! is_array($current)) {
        update_option('unmam_settings', $defaults);
    } elseif (array_diff_key($defaults, $current)) {
        update_option('unmam_settings', array_merge($defaults, $current));
    }

    // Migrate old settings if they exist (from previous plugin versions)
    $old_settings = get_option('aioms_settings');
    if ($old_settings && ! get_option('unmam_settings')) {
        update_option('unmam_settings', $old_settings);
        delete_option('aioms_settings');
    }
    // Also check for even older settings
    $older_settings = get_option('mui_settings');
    if ($older_settings && ! get_option('unmam_settings')) {
        update_option('unmam_settings', $older_settings);
        delete_option('mui_settings');
    }

    flush_rewrite_rules();
}

/**
 * Network-active: give this site its tables and hourly event if it has never had them.
 *
 * Done here rather than by looping every site at activation, which can time out on a
 * big network. No settings record is written; get_setting() falls back to the defaults.
 */
function unmam_maybe_setup_site()
{
    if (! is_multisite()) {
        return;
    }

    $network = (array) get_site_option('active_sitewide_plugins', array());
    if (! isset($network[UNMAM_PLUGIN_BASENAME])) {
        return;
    }

    if (false === get_option('unmam_db_version')) {
        UNMAM_Database::create_tables();
    }

    // Also missing after a network deactivate and reactivate.
    if (! wp_next_scheduled('unmam_background_scan')) {
        wp_schedule_event(time(), 'hourly', 'unmam_background_scan');
    }
}

/**
 * Deleting a subsite only drops the tables core knows about.
 *
 * @param string[] $tables  Tables core is about to drop.
 * @param int      $site_id Site being deleted.
 * @return string[]
 */
function unmam_drop_site_tables($tables, $site_id)
{
    global $wpdb;

    $prefix = $wpdb->get_blog_prefix($site_id);
    $tables = (array) $tables;
    foreach (array('unmam_media_references', 'unmam_scan_progress', 'unmam_attachment_history') as $name) {
        $tables[] = $prefix . $name;
    }

    return $tables;
}

/**
 * Plugin deactivation callback
 *
 * @param bool $network_wide Deactivated for the whole network.
 */
function unmam_deactivate_plugin($network_wide = false)
{
    // Past wp_is_large_network() the subsites keep their hourly event, which does
    // nothing while we're inactive, until uninstall.php clears it.
    if (! is_multisite() || ! $network_wide || wp_is_large_network()) {
        unmam_clear_scheduled_events();
        return;
    }

    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
        switch_to_blog($site_id);
        // Leave a site alone that also has us activated on its own.
        if (! in_array(UNMAM_PLUGIN_BASENAME, (array) get_option('active_plugins', array()), true)) {
            unmam_clear_scheduled_events();
        }
        restore_current_blog();
    }
}

function unmam_clear_scheduled_events()
{
    wp_clear_scheduled_hook('unmam_background_scan');
    wp_clear_scheduled_hook('unmam_process_batch');
    wp_clear_scheduled_hook('unmam_process_job');
    // Also clear legacy hooks from previous plugin versions
    wp_clear_scheduled_hook('aioms_background_scan');
    wp_clear_scheduled_hook('mui_process_batch');
    wp_clear_scheduled_hook('mui_process_job');
}

/**
 * Main plugin class
 */
final class Unattached_Media_Manager
{

    /**
     * Single instance
     *
     * @var Unattached_Media_Manager|null
     */
    private static $instance = null;

    /**
     * Get singleton instance
     *
     * @return Unattached_Media_Manager
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required files
     */
    private function load_dependencies()
    {
        // Core classes
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-history.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-database.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-reference-extractor.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-file-walker.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-file-scanner.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-design-content.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-resource-monitor.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-scanner.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-attachment-manager.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-background-processor.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/class-unmam-job-queue.php';

        // Parsers
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-parser-interface.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-term-parser-interface.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-content-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-block-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-acf-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-meta-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-options-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-widget-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-elementor-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-metabox-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-woocommerce-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-seo-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-custom-table-parser.php';
        require_once UNMAM_PLUGIN_DIR . 'includes/parsers/class-unmam-design-parser.php';

        // Admin
        if (is_admin()) {
            require_once UNMAM_PLUGIN_DIR . 'includes/admin/class-unmam-admin.php';
            require_once UNMAM_PLUGIN_DIR . 'includes/admin/class-unmam-bulk-actions.php';
        }
        // Not admin-only: front-end page builders open the media modal too.
        require_once UNMAM_PLUGIN_DIR . 'includes/admin/class-unmam-media-modal.php';

        // REST API
        require_once UNMAM_PLUGIN_DIR . 'includes/api/class-unmam-rest-controller.php';

        // WP-CLI
        if (defined('WP_CLI') && WP_CLI) {
            require_once UNMAM_PLUGIN_DIR . 'includes/cli/class-unmam-cli-commands.php';
        }
    }

    /**
     * Initialize hooks
     */
    private function init_hooks()
    {
        // Initialize components
        add_action('init', array($this, 'init'));
        add_action('rest_api_init', array($this, 'init_rest_api'));

        // Background processing
        add_action('unmam_background_scan', array($this, 'run_background_scan'));
        add_action('unmam_index_single_post', array($this, 'index_single_post'), 10, 1);
        add_action('unmam_index_single_term', array($this, 'index_single_term'), 10, 2);

        // Real-time indexing hooks
        add_action('save_post', array($this, 'on_post_save'), 20, 2);
        add_action('delete_post', array($this, 'on_post_delete'));
        add_action('add_attachment', array($this, 'on_attachment_add'));
        add_action('delete_attachment', array($this, 'on_attachment_delete'));
        add_action('updated_post_meta', array($this, 'on_meta_update'), 10, 4);
        add_action('added_post_meta', array($this, 'on_meta_add'), 10, 4);
        add_action('deleted_post_meta', array($this, 'on_meta_delete'), 10, 4);

        // Term indexing hooks, parity with the post hooks above
        add_action('created_term', array($this, 'on_term_save'), 10, 3);
        add_action('edited_term', array($this, 'on_term_save'), 10, 3);
        add_action('added_term_meta', array($this, 'on_term_meta_update'), 10, 4);
        add_action('updated_term_meta', array($this, 'on_term_meta_update'), 10, 4);
        add_action('deleted_term_meta', array($this, 'on_term_meta_update'), 10, 4);
        add_action('delete_term', array($this, 'on_term_delete'), 10, 3);

        // Theme and plugin changes the file scan has not seen yet
        add_action('upgrader_process_complete', array($this, 'on_upgrade_complete'), 10, 2);
        add_action('deleted_plugin', array('UNMAM_File_Scanner', 'plugin_deleted'));
        add_action('deleted_theme', array('UNMAM_File_Scanner', 'mark_changed'));

        // ACF specific hooks
        add_action('acf/save_post', array($this, 'on_acf_save'), 20);
    }

    /**
     * Initialize plugin
     */
    public function init()
    {
        // Note: Translations are automatically loaded by WordPress.org for hosted plugins (since WP 4.6).

        // Initialize admin
        if (is_admin()) {
            UNMAM_Admin::instance();
            UNMAM_Bulk_Actions::instance();
        }
        UNMAM_Media_Modal::instance();

        // Initialize background processor (always, for cron support)
        UNMAM_Background_Processor::instance();

        // Initialize job queue (for background bulk operations)
        UNMAM_Job_Queue::instance();

        // Register WP-CLI commands
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('unmam', 'UNMAM_CLI_Commands');
        }
    }

    /**
     * Initialize REST API
     */
    public function init_rest_api()
    {
        $controller = new UNMAM_REST_Controller();
        $controller->register_routes();
    }

    /**
     * Run background scan
     */
    public function run_background_scan()
    {
        $scanner = UNMAM_Scanner::instance();
        $scanner->run_batch();
    }

    /**
     * Index a single post
     *
     * @param int $post_id Post ID.
     */
    public function index_single_post($post_id)
    {
        $scanner = UNMAM_Scanner::instance();
        $scanner->index_post($post_id);
    }

    /**
     * Index a single term
     *
     * @param int         $term_id  Term ID.
     * @param string|null $taxonomy Taxonomy slug, resolved from the term when omitted.
     */
    public function index_single_term($term_id, $taxonomy = null)
    {
        $scanner = UNMAM_Scanner::instance();
        $scanner->index_term($term_id, $taxonomy);
    }

    /**
     * Handle post save
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function on_post_save($post_id, $post)
    {
        // Skip autosaves and revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (wp_is_post_revision($post_id)) {
            return;
        }

        // Schedule reindex for this post
        wp_schedule_single_event(time() + 5, 'unmam_index_single_post', array($post_id));
    }

    /**
     * Handle post deletion
     *
     * @param int $post_id Post ID.
     */
    public function on_post_delete($post_id)
    {
        UNMAM_Database::delete_references_by_source($post_id);
    }

    /**
     * Handle attachment creation
     *
     * @param int $attachment_id Attachment ID.
     */
    public function on_attachment_add($attachment_id)
    {
        // New attachments don't have references yet, nothing to do
    }

    /**
     * Handle attachment deletion
     *
     * @param int $attachment_id Attachment ID.
     */
    public function on_attachment_delete($attachment_id)
    {
        UNMAM_Database::delete_references_by_attachment($attachment_id);
    }

    /**
     * Handle meta update
     *
     * @param int    $meta_id    Meta ID.
     * @param int    $object_id  Object ID.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     */
    public function on_meta_update($meta_id, $object_id, $meta_key, $meta_value)
    {
        // Skip internal meta
        if (strpos($meta_key, '_unmam_') === 0) {
            return;
        }

        // Schedule reindex
        wp_schedule_single_event(time() + 5, 'unmam_index_single_post', array($object_id));
    }

    /**
     * Handle meta add
     *
     * @param int    $meta_id    Meta ID.
     * @param int    $object_id  Object ID.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     */
    public function on_meta_add($meta_id, $object_id, $meta_key, $meta_value)
    {
        $this->on_meta_update($meta_id, $object_id, $meta_key, $meta_value);
    }

    /**
     * Handle meta delete
     *
     * @param array  $meta_ids   Meta IDs.
     * @param int    $object_id  Object ID.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     */
    public function on_meta_delete($meta_ids, $object_id, $meta_key, $meta_value)
    {
        wp_schedule_single_event(time() + 5, 'unmam_index_single_post', array($object_id));
    }

    /**
     * Handle term creation and edits
     *
     * @param int    $term_id  Term ID.
     * @param int    $tt_id    Term taxonomy ID.
     * @param string $taxonomy Taxonomy slug.
     */
    public function on_term_save($term_id, $tt_id, $taxonomy)
    {
        wp_schedule_single_event(time() + 5, 'unmam_index_single_term', array($term_id, $taxonomy));
    }

    /**
     * Handle term deletion
     *
     * @param int    $term_id  Term ID.
     * @param int    $tt_id    Term taxonomy ID.
     * @param string $taxonomy Taxonomy slug.
     */
    public function on_term_delete($term_id, $tt_id, $taxonomy)
    {
        // The term itself is gone, so every context (including the WooCommerce
        // category-thumbnail row) should go with it.
        UNMAM_Database::delete_references_by_source($term_id, 'term');
    }

    /**
     * Handle term meta add/update/delete
     *
     * @param int|array $meta_id    Meta ID (or IDs, on delete).
     * @param int       $object_id  Term ID.
     * @param string    $meta_key   Meta key.
     * @param mixed     $meta_value Meta value.
     */
    public function on_term_meta_update($meta_id, $object_id, $meta_key, $meta_value)
    {
        // Skip internal meta
        if (strpos($meta_key, '_unmam_') === 0) {
            return;
        }

        // Taxonomy isn't known here; index_term() resolves it from the term.
        wp_schedule_single_event(time() + 5, 'unmam_index_single_term', array($object_id));
    }

    /**
     * Note a theme or plugin install or update, so the file scan notice asks for a new scan.
     *
     * @param WP_Upgrader $upgrader   Upgrader instance, not used.
     * @param array       $hook_extra What was upgraded; type is plugin, theme, core or translation.
     */
    public function on_upgrade_complete($upgrader, $hook_extra)
    {
        if (is_array($hook_extra) && isset($hook_extra['type']) && in_array($hook_extra['type'], array('theme', 'plugin'), true)) {
            UNMAM_File_Scanner::mark_changed();
        }
    }

    /**
     * Handle ACF save
     *
     * @param int|string $post_id Post ID, or a non-post ACF context like 'options' or 'term_123'.
     */
    public function on_acf_save($post_id)
    {
        // ACF passes 'term_123' for a term save.
        if (is_string($post_id) && strpos($post_id, 'term_') === 0) {
            wp_schedule_single_event(time() + 5, 'unmam_index_single_term', array((int) substr($post_id, 5)));
            return;
        }

        // ACF uses options for some fields
        if ($post_id === 'options' || strpos((string) $post_id, 'options') !== false) {
            $scanner = UNMAM_Scanner::instance();
            $scanner->index_options();
            return;
        }

        // Schedule reindex
        wp_schedule_single_event(time() + 5, 'unmam_index_single_post', array($post_id));
    }

    /**
     * Get plugin settings
     *
     * @param string|null $key Optional specific setting key.
     * @return mixed
     */
    public static function get_setting($key = null)
    {
        $stored = get_option('unmam_settings');

        // Migrations below are written back only to a record that exists. With none (uninstall.php
        // just deleted it while this request still has the plugin loaded, or activation never ran
        // on this site) they stay in memory. Saving them used to leave a record with no scan
        // switches, which the next activation kept and the scanner then read as all off.
        $exists   = is_array($stored);
        $stored   = $exists ? $stored : array();
        $defaults = unmam_default_settings();
        $dirty    = (bool) array_diff_key($defaults, $stored);

        // A missing switch means its default, the way the settings screen already shows it.
        // This also covers the 1.0.8 scan_post_types, 1.0.9 scan_custom_tables and 1.4.0
        // scan_files upgrades; a saved false stays false.
        $settings = array_merge($defaults, $stored);

        // Post types registered after this setting was first stored were silently never
        // scanned, because the stored list is a snapshot. Install any plugin that adds a
        // post type and every image used only there gets reported unused. Reconcile on read
        // so new types are picked up, while remembering which types have already been
        // offered: that is what separates "never seen this type" from "the admin turned it
        // off", so an unticked type stays unticked.
        if (is_array($settings) && isset($settings['scan_post_types'])) {
            $candidates = unmam_get_scannable_post_type_candidates();

            if (isset($settings['scan_post_types_known']) && is_array($settings['scan_post_types_known'])) {
                $known      = $settings['scan_post_types_known'];
                $newly_seen = array_values(array_diff($candidates, $known));
            } else {
                // First run after upgrading. There is no record of what was offered before,
                // so treat everything registered right now as already offered and decided on.
                // Falling back to the admin's own selection here would read every type they
                // had deliberately unticked as brand new and switch it back on.
                $known      = $candidates;
                $newly_seen = array();
            }

            if ($newly_seen || ! isset($settings['scan_post_types_known'])) {
                $settings['scan_post_types']       = array_values(array_unique(array_merge($settings['scan_post_types'], $newly_seen)));
                $settings['scan_post_types_known'] = array_values(array_unique(array_merge($known, $candidates)));
                $dirty = true;
            }
        }

        // Lazy migration: 1.3.0 introduced scan_taxonomies. Terms scanning is on by
        // default, for fresh installs and for sites upgrading in place, so this seeds
        // the full candidate set rather than leaving the feature off until the admin
        // opts in.
        if (is_array($settings) && ! isset($settings['scan_taxonomies'])) {
            $settings['scan_taxonomies'] = unmam_get_scannable_taxonomy_candidates();
            $dirty = true;
        }

        // Same reconciliation as scan_post_types above, for taxonomies registered
        // after this setting was first stored.
        if (is_array($settings) && isset($settings['scan_taxonomies'])) {
            $tax_candidates = unmam_get_scannable_taxonomy_candidates();

            if (isset($settings['scan_taxonomies_known']) && is_array($settings['scan_taxonomies_known'])) {
                $tax_known      = $settings['scan_taxonomies_known'];
                $tax_newly_seen = array_values(array_diff($tax_candidates, $tax_known));
            } else {
                // First run after upgrading: seed known with the current candidate set,
                // never with the admin's selection, or every deliberately unticked
                // taxonomy reads as brand new and switches back on.
                $tax_known      = $tax_candidates;
                $tax_newly_seen = array();
            }

            if ($tax_newly_seen || ! isset($settings['scan_taxonomies_known'])) {
                $settings['scan_taxonomies']       = array_values(array_unique(array_merge($settings['scan_taxonomies'], $tax_newly_seen)));
                $settings['scan_taxonomies_known'] = array_values(array_unique(array_merge($tax_known, $tax_candidates)));
                $dirty = true;
            }
        }

        if ($dirty && $exists) {
            update_option('unmam_settings', $settings);
        }

        if (null === $key) {
            return $settings;
        }

        return isset($settings[$key]) ? $settings[$key] : null;
    }

    /**
     * Update plugin setting
     *
     * @param string $key   Setting key.
     * @param mixed  $value Setting value.
     */
    public static function update_setting($key, $value)
    {
        $settings = self::get_setting();
        $settings[$key] = $value;
        update_option('unmam_settings', $settings);
    }
}

/**
 * Initialize the plugin
 *
 * @return Unattached_Media_Manager
 */
function unmam()
{
    return Unattached_Media_Manager::instance();
}

// Start the plugin
unmam();
