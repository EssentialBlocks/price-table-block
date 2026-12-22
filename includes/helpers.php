<?php

/**
 * Load google fonts.
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

class Price_Table_Helper
{

    private static $instance;

    /**
     * Registers the plugin.
     */
    public static function register()
    {
        if (null === self::$instance) {
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * The Constructor.
     */
    public function __construct()
    {
        add_action('admin_enqueue_scripts', array($this, 'enqueues'));
    }

    /**
     * Load fonts.
     *
     * @access public
     */
    public function enqueues($hook)
    {
        global $pagenow;

        if (!defined('PRICE_TABLE_BLOCKS_ADMIN_PATH') || !defined('PRICE_TABLE_BLOCKS_ADMIN_URL')) {
            return;
        }

        /**
         * str_contains() is PHP 8.0+ (polyfilled by WP core only since 5.9), so
         * strpos() is used instead to keep the whole supported range working.
         */
        $query_string = isset($_SERVER['QUERY_STRING'])
            ? sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING']))
            : '';

        /**
         * Only for Admin Add/Edit Pages
         */
        if ($hook == 'post-new.php' || $hook == 'post.php' || $hook == 'site-editor.php' || ($pagenow == 'themes.php' && !empty($query_string) && strpos($query_string, 'gutenberg-edit-site') !== false)) {

            /**
             * `include_once` returns bool true when the file was already loaded,
             * which fatals on PHP 8 once the result is used as an array. Read the
             * generated asset file with `include` and normalise the result.
             */
            $controls_asset_path   = PRICE_TABLE_BLOCKS_ADMIN_PATH . '/dist/modules.asset.php';
            $controls_dependencies = file_exists($controls_asset_path) ? include $controls_asset_path : array();

            if (!is_array($controls_dependencies)) {
                $controls_dependencies = array();
            }
            $controls_deps    = isset($controls_dependencies['dependencies']) && is_array($controls_dependencies['dependencies'])
                ? $controls_dependencies['dependencies']
                : array();
            $controls_version = isset($controls_dependencies['version'])
                ? $controls_dependencies['version']
                : PRICE_TABLE_BLOCKS_VERSION;

            /**
             * The controls bundle contains Babel-compiled `async`/`await` (the font
             * picker requests `/wp/v2/font-families`), which resolves
             * `window.regeneratorRuntime` at call time. DependencyExtractionWebpackPlugin
             * externalises that global but emits `wp-polyfill` instead of the
             * `regenerator-runtime` handle, because wp-polyfill used to bundle it.
             * WordPress 7.1's wp-polyfill no longer carries it, and core registers
             * `regenerator-runtime` with no dependents, so it never loads unless asked
             * for. Without this the font picker throws "Cannot read properties of
             * undefined (reading 'mark')" the moment the Typography panel is opened.
             */
            wp_register_script(
                "eb-price-table-blocks-controls-util",
                PRICE_TABLE_BLOCKS_ADMIN_URL . 'dist/modules.js',
                array_values(array_unique(array_merge($controls_deps, ['lodash', 'regenerator-runtime']))),
                $controls_version,
                true
            );

            /**
             * `PriceTableBlockLocalize`, not `EssentialBlocksLocalize`.
             *
             * wp_localize_script() prints a plain global `var`. Every Essential
             * Blocks plugin printed the same name, so whichever printed last
             * replaced everyone else's data, and the bundles read it at render
             * time; a last printer without `responsiveBreakpoints` turned every
             * plugin's editor media queries into `max-width: undefinedpx`.
             *
             * The build maps the free `EssentialBlocksLocalize` /
             * `eb_conditional_localize` references in dist/modules.js onto these
             * names (config/localize.js, config/modules.webpack.config.js).
             */
            wp_localize_script('eb-price-table-blocks-controls-util', 'PriceTableBlockLocalize', array(
                // Kept as a float: the bundled controls JS compares it numerically
                // (`eb_wp_version >= 5.8`). Changing the type would break that check.
                'eb_wp_version' => (float) get_bloginfo('version'),
                'eb_wp_version_string' => get_bloginfo('version'),
                'rest_rootURL' => get_rest_url(),
                'eb_plugins_url' => PRICE_TABLE_BLOCKS_ADMIN_URL,
                'ajax_url' => admin_url('admin-ajax.php'),
				'fontAwesome' => "true",
                'googleFont' => 'true',
                'is_pro_active' => 'false',
                /**
                 * StyleComponent builds the editor preview's media queries from
                 * `responsiveBreakpoints`. Without it the editor emitted
                 * `@media all and (max-width: undefinedpx)`, so every
                 * tablet/mobile rule was discarded in the editor preview.
                 */
                'responsiveBreakpoints' => self::get_responsive_breakpoints(),
                // Destructured / indexed without an optional chain by the controls.
                'all_blocks' => (object) array(),
                'all_blocks_default' => (object) array(),
            ));

            if ($hook == 'post-new.php' || $hook == 'post.php') {
                wp_localize_script('eb-price-table-blocks-controls-util', 'PriceTableBlockConditionalLocalize', array(
                    'editor_type' => 'edit-post'
                ));
            } else if ($hook == 'site-editor.php' || $pagenow == 'themes.php') {
                wp_localize_script('eb-price-table-blocks-controls-util', 'PriceTableBlockConditionalLocalize', array(
                    'editor_type' => 'edit-site'
                ));
            }

            /**
             * Enqueued directly, not merely as a dependency of `price-table-block-controls-css`.
             *
             * This handle is shared with the other Essential Blocks standalone
             * plugins, and `WP_Dependencies::add()` returns early when a handle is
             * already registered, so a sibling's copy can win. Enqueuing it on its
             * own line loads the icon picker's styles whoever owns the handle.
             */
			wp_enqueue_style(
				'essential-blocks-iconpicker-css',
				PRICE_TABLE_BLOCKS_ADMIN_URL . 'dist/style-modules.css',
				[],
				PRICE_TABLE_BLOCKS_VERSION,
				'all'
			);

            /**
             * The icon picker's grid and preview render in the editor sidebar,
             * which is the admin document — not the iframed canvas the block's
             * `editor_style` is collected for. Font Awesome reaches it only
             * incidentally, through whichever plugin happens to own the shared
             * `fontawesome-frontend-css` handle, and when that owner ships Font
             * Awesome 5 every FA6-only icon in the picker draws as blank space.
             *
             * Enqueuing the scoped compatibility layer here puts Font Awesome 6
             * (its registered dependency) and the `#wipIcon` /
             * `.wip-iconpicker-popup` overrides in the admin document directly,
             * so the picker no longer depends on that race. Registered on `init`
             * in the plugin bootstrap; `admin_enqueue_scripts` runs after it.
             */
            wp_enqueue_style( 'eb-price-table-fontawesome-compat' );

            wp_enqueue_style(
                'price-table-block-controls-css',
                PRICE_TABLE_BLOCKS_ADMIN_URL . 'dist/modules.css',
                array('essential-blocks-iconpicker-css'),
                $controls_version,
                'all'
            );
        }
    }
    /**
     * Responsive breakpoints used by the editor preview.
     *
     * Mirrors EbStyleHandlerParseCss::get_responsive_breakpoints() so the editor's
     * media queries match the ones the style handler writes into the frontend CSS.
     * Read-only on purpose — unlike the style handler, this never writes the option
     * back, because it runs on every admin enqueue.
     *
     * @return array{tablet:int,mobile:int}
     */
    public static function get_responsive_breakpoints()
    {
        $defaults = array('tablet' => 1024, 'mobile' => 767);

        $settings = get_option('eb_settings', array());
        if (!is_array($settings) || !isset($settings['responsiveBreakpoints'])) {
            return $defaults;
        }

        $breakpoints = $settings['responsiveBreakpoints'];
        if (is_string($breakpoints)) {
            if ('' === $breakpoints) {
                return $defaults;
            }
            $breakpoints = json_decode(html_entity_decode(stripslashes($breakpoints)), true);
        }

        $breakpoints = is_array($breakpoints) ? $breakpoints : (array) $breakpoints;

        return array(
            'tablet' => isset($breakpoints['tablet']) && is_numeric($breakpoints['tablet'])
                ? (int) $breakpoints['tablet']
                : $defaults['tablet'],
            'mobile' => isset($breakpoints['mobile']) && is_numeric($breakpoints['mobile'])
                ? (int) $breakpoints['mobile']
                : $defaults['mobile'],
        );
    }

    public static function get_block_register_path($blockname, $blockPath)
    {
        /**
         * register_block_type() only accepts a block.json directory since WP 5.8;
         * earlier releases must be handed the block name. version_compare() is used
         * because a float cast of the version string is lossy ("6.10" becomes 6.1).
         */
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            return $blockPath;
        }

        return $blockname;
    }

    /**
     * Replace link targets that would run script (javascript:, vbscript:, data:) with "#".
     *
     * Other links are left byte for byte as saved. Needs the HTML API
     * (WordPress 6.2+); on older versions the markup is returned as is.
     *
     * @param string $content Saved block markup.
     * @return string
     */
    public static function sanitize_links($content)
    {
        if (!is_string($content) || false === stripos($content, '<a') || !class_exists('WP_HTML_Tag_Processor')) {
            return $content;
        }

        $tags    = new WP_HTML_Tag_Processor($content);
        // Only schemes that run script are dropped; app links such as whatsapp: are kept.
        $blocked = array('javascript', 'vbscript', 'data');
        while ($tags->next_tag('a')) {
            $href = $tags->get_attribute('href');
            if (!is_string($href)) {
                continue;
            }
            // Browsers ignore leading/trailing control characters and spaces,
            // and tabs or newlines anywhere, when they read a URL's scheme.
            $normalised = preg_replace('/[\t\n\r]/', '', trim($href, "\x00..\x20"));
            if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $normalised, $scheme) && in_array(strtolower($scheme[1]), $blocked, true)) {
                $tags->set_attribute('href', '#');
            }
        }

        return $tags->get_updated_html();
    }
}
Price_Table_Helper::register();
