<?php
/**
 * Plugin Name: Disciple.Tools - Journeys
 * Plugin URI: https://github.com/cairocoder01/dt-journeys
 * Description: Disciple.Tools - Journeys is intended to help developers and integrator jumpstart their extension of the Disciple.Tools system.
 * Text Domain: dt-journeys
 * Domain Path: /languages
 * Version:  0.1.3
 * Author URI: https://github.com/DiscipleTools
 * GitHub Plugin URI: https://github.com/cairocoder01/dt-journeys
 * Requires at least: 4.7.0
 * Requires PHP: 8.2
 * (Requires 4.7+ because of the integration of the REST API at 4.7 and the security requirements of this milestone version.)
 * Tested up to: 5.6
 *
 * @package Disciple_Tools
 * @link    https://github.com/DiscipleTools
 * @license GPL-2.0 or later
 *          https://www.gnu.org/licenses/gpl-2.0.html
 */

/**
 * Disciple.Tools - Journeys
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Gets the instance of the `Dt_Journeys` class.
 *
 * @since  0.1
 * @access public
 * @return object|bool
 */
function disciple_tools_journeys() {
    $dt_journeys_required_dt_theme_version = '1.19';
    $wp_theme = wp_get_theme();
    $version = $wp_theme->version;

    /*
     * Check if the Disciple.Tools theme is loaded and is the latest required version
     */
    $is_theme_dt = class_exists( 'Disciple_Tools' );
    if ( $is_theme_dt && version_compare( $version, $dt_journeys_required_dt_theme_version, '<' ) ) {
        add_action( 'admin_notices', 'dt_journeys_hook_admin_notice' );
        add_action( 'wp_ajax_dismissed_notice_handler', 'dt_hook_ajax_notice_handler' );
        return false;
    }
    if ( !$is_theme_dt ){
        return false;
    }
    /**
     * Load useful function from the theme
     */
    if ( !defined( 'DT_FUNCTIONS_READY' ) ){
        require_once get_template_directory() . '/dt-core/global-functions.php';
    }

    return Dt_Journeys::instance();
}
add_action( 'after_setup_theme', 'disciple_tools_journeys', 20 );

//register the D.T Plugin
add_filter( 'dt_plugins', function ( $plugins ){
    $plugin_data = get_file_data( __FILE__, [ 'Version' => 'Version', 'Plugin Name' => 'Plugin Name' ], false );
    $plugins['dt-journeys'] = [
        'plugin_url' => trailingslashit( plugin_dir_url( __FILE__ ) ),
        'version' => $plugin_data['Version'] ?? null,
        'name' => $plugin_data['Plugin Name'] ?? null,
    ];
    return $plugins;
});

/**
 * Singleton class for setting up the plugin.
 *
 * @since  0.1
 * @access public
 */
class Dt_Journeys {

    private static $_instance = null;
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    private function __construct() {
        $is_rest = dt_is_rest();
        /**
         * @todo Decide if you want to use the REST API example
         * To remove: delete this following line and remove the folder named /rest-api
         */
        if ( $is_rest && strpos( dt_get_url_path(), 'dt-journeys' ) !== false ) {
            require_once( 'rest-api/rest-api.php' ); // adds starter rest api class
        }

        /**
         * @todo Decide if you want to create a new post type
         * To remove: delete the line below and remove the folder named /post-type
         */
        require_once( 'post-type/loader.php' ); // add starter post type extension to Disciple.Tools system

        // Progress service: tracks a record's progress through a journey (post meta).
        require_once( 'progress/loader.php' );

        /**
         * @todo Decide if you want to create a custom site-to-site link
         * To remove: delete the line below and remove the folder named /site-link
         */
        require_once( 'site-link/custom-site-to-site-links.php' ); // add site to site link class and capabilities

        /**
         * @todo Decide if you want to add new charts to the metrics section
         * To remove: delete the line below and remove the folder named /charts
         */
        if ( strpos( dt_get_url_path(), 'metrics' ) !== false || ( $is_rest && strpos( dt_get_url_path(), 'dt-journeys-metrics' ) !== false ) ){
            require_once( 'charts/charts-loader.php' );  // add custom charts to the metrics area
        }

        /**
         * @todo Decide if you want to add a custom tile or settings page tile
         * To remove: delete the lines below and remove the folder named /tile
         */
        require_once( 'tile/custom-tile.php' ); // add custom tile
        if ( 'settings' === dt_get_url_path() && ! $is_rest ) {
            require_once( 'tile/profile-settings-tile.php' ); // add custom settings page tile
        }

        /**
         * @todo Decide if you want to add a custom admin page in the admin area
         * To remove: delete the 3 lines below and remove the folder named /admin
         */
        if ( is_admin() ) {
            require_once( 'admin/admin-menu-and-tabs.php' ); // adds starter admin page and section for plugin
        }

        /**
         * @todo Decide if you want to support localization of your plugin
         * To remove: delete the line below and remove the folder named /languages
         */
        $this->i18n();

        /**
         * @todo Decide if you want to customize links for your plugin in the plugin admin area
         * To remove: delete the lines below and remove the function named "plugin_description_links"
         */
        if ( is_admin() ) { // adds links to the plugin description area in the plugin admin list.
            add_filter( 'plugin_row_meta', [ $this, 'plugin_description_links' ], 10, 4 );
        }

        /**
         * @todo Decide if you want to create default workflows
         * To remove: delete the line below and remove the folder named /workflows
         */
        require_once( 'workflows/workflows.php' );
        add_action( 'wp_enqueue_scripts', [ $this, 'scripts' ], 99 );

        add_action( 'init', [ self::class, 'add_rewrite_rules' ] );
        add_filter( 'query_vars', [ $this, 'register_query_vars' ] );
        add_action( 'template_include', [ $this, 'load_journeys_template' ] );
        add_filter( 'dt_nav', function ( $nav ){
            $can_manage_journeys = current_user_can( 'manage_journeys' ) || current_user_can( 'manage_dt' );

            $nav['admin']['settings']['submenu']['journeys'] = [
                'label'  => __( 'Journeys', 'disciple_tools' ),
                'link'   => site_url( '/admin/journeys/' ),
                'hidden' => ! $can_manage_journeys,
                'icon'   => get_template_directory_uri() . '/dt-assets/images/settings.svg'
            ];
            return $nav;
        });

        add_filter( 'wp_script_attributes', [ $this, 'script_attributes' ] );
    }

    public static function add_rewrite_rules() {
        add_rewrite_rule( '^admin/journeys/new/?$', 'index.php?post_type=journeys&dt_journey=1', 'top' );
        add_rewrite_rule( '^admin/journeys/([0-9]+)/?$', 'index.php?post_type=journeys&dt_journey=1&dt_journey_id=$matches[1]', 'top' );
        add_rewrite_rule( '^admin/journeys/?$', 'index.php?post_type=journeys&dt_journeys_page=1', 'top' );
    }

    public function register_query_vars( $query_vars ) {
        $query_vars[] = 'dt_journeys_page';
        $query_vars[] = 'dt_journey';
        $query_vars[] = 'dt_journey_id';
        return $query_vars;
    }

    public function load_journeys_template( $template ) {
        $plugin_dir         = plugin_dir_path( __FILE__ );
        $dt_journeys_page   = get_query_var( 'dt_journeys_page' );
        $dt_journey = get_query_var( 'dt_journey' );

        if ( $dt_journeys_page || $dt_journey ) {
            if ( ! current_user_can( 'manage_journeys' ) && ! current_user_can( 'manage_dt' ) ) {
                status_header( 403 );
                wp_die(
                    esc_html__( 'You don\'t have access to Journeys admin.', 'disciple_tools' ),
                    esc_html__( 'Access Denied', 'disciple_tools' ),
                    [ 'response' => 403 ]
                );
            }

            if ( $dt_journeys_page ) {
                $custom_template = $plugin_dir . 'templates/template-journeys.php';
                if ( file_exists( $custom_template ) ) {
                    return $custom_template;
                }
            }

            if ( $dt_journey ) {
                $custom_template = $plugin_dir . 'templates/template-journey-details.php';
                if ( file_exists( $custom_template ) ) {
                    return $custom_template;
                }
            }
        }

        return $template;
    }

    public function scripts() {
        if ( get_query_var( 'dt_journeys_page' ) ) {

            wp_enqueue_style( 'journeys_table', plugin_dir_url( __FILE__ ) . 'templates/journeys-table.css', [], filemtime( dirname( __FILE__ ) . '/templates/journeys-table.css' ) );

            wp_enqueue_script( 'journeys_table', plugin_dir_url( __FILE__ ) . 'templates/journeys-table.js', [ 'jquery' ], filemtime( dirname( __FILE__ ) . '/templates/journeys-table.js' ), true );

            $post_settings = DT_Posts::get_post_settings( 'journeys' );
            $journey_fields = isset( $post_settings['fields'] ) ? $post_settings['fields'] : [];
            $role_options = $journey_fields['journey_roles']['default'] ?? [];
            $role_labels = [];
            foreach ( $role_options as $key => $data ) {
                $role_labels[] = [
                    'id'    => $key,
                    'label' => isset( $data['label'] ) ? $data['label'] : $key,
                ];
            }

            $category_options = DT_Posts::get_multi_select_options( 'journeys', 'journey_category', $search = '' );
            $category_labels = [];
            foreach ( $category_options as $category ) {
                $category_labels[] = [
                    'id'    => $category,
                    'label' => $category,
                ];
            }

            $presets       = [];
            $presets_dir   = trailingslashit( plugin_dir_path( __FILE__ ) ) . 'presets/';
            $manifest_path = $presets_dir . 'manifest.json';

            if ( file_exists( $manifest_path ) ) {
                $manifest = json_decode( file_get_contents( $manifest_path ), true );

                if ( ! empty( $manifest['presets'] ) && is_array( $manifest['presets'] ) ) {
                    foreach ( $manifest['presets'] as $entry ) {
                        if ( empty( $entry['file'] ) || 0 !== validate_file( $entry['file'] ) ) {
                            continue;
                        }

                        $file_path = $presets_dir . ltrim( $entry['file'], '/' );
                        if ( ! file_exists( $file_path ) ) {
                            continue;
                        }

                        $preset_data = json_decode( file_get_contents( $file_path ), true );
                        if ( is_array( $preset_data ) && ! empty( $preset_data['name'] ) ) {
                            $preset_data['id']               = $preset_data['id'] ?? ( $entry['id'] ?? '' );
                            $preset_data['journey_order']    = $preset_data['journey_order'] ?? ( $entry['journey_order'] ?? 0 );
                            $preset_data['journey_category'] = $preset_data['journey_category'] ?? ( ! empty( $entry['category'] ) ? [ $entry['category'] ] : [] );

                            $presets[] = $preset_data;
                        }
                    }
                }
            }

            wp_localize_script( 'journeys_table', 'journeys_table', [
                'translations' => [
                    'go' => __( 'Go', 'disciple_tools' ),
                    'search' => __( 'Search', 'disciple_tools' ),
                    'journeys' => __( 'Journeys', 'disciple_tools' ),
                    'showing_x_of_y' => __( 'Showing %1$s of %2$s', 'disciple_tools' ),
                    'create_journey' => __( 'New Journey', 'disciple_tools' ),
                    'import_preset' => __( 'Import Preset', 'disciple_tools' ),
                    'no_journeys' => __( 'No Journeys created', 'disciple_tools' ),
                    'no_journeys_desc' => __( 'Build one from scratch or import a starter preset (Seeker Path, T4T, Zúme...)', 'disciple_tools' ),
                    'delete_journey' => __( 'Delete Journey', 'disciple_tools' ),
                    'no_preset_journeys' => __( 'No preset journeys available.', 'disciple_tools' ),
                    'delete_confirmation' => __( 'Are you sure you want to delete this journey? All of its stages will also be deleted.', 'disciple_tools' ),
                    'confirm' => __( 'Confirm', 'disciple_tools' ),
                    'import' => __( 'Import', 'disciple_tools' ),
                    'delete' => __( 'Delete', 'disciple_tools' ),
                    'updated' => __( 'Updated', 'disciple_tools' ),
                    'open' => __( 'Open', 'disciple_tools' ),
                    'undo' => __( 'Undo', 'disciple_tools' ),
                    'duplicate' => __( 'Duplicate', 'disciple_tools' ),
                    'journey_duplicated' => __( 'Copy of %s created', 'disciple_tools' ),
                    'journey_duplicated_fallback' => __( 'Journey duplicated', 'disciple_tools' ),
                    'filter_title' => __( 'Filter', 'disciple_tools' ),
                    'sort_by' => __( 'Sort by', 'disciple_tools' ),
                    'category' => __( 'Category', 'disciple_tools' ),
                    'roles' => __( 'Roles', 'disciple_tools' ),
                    'apply_filters' => __( 'Apply filters', 'disciple_tools' ),
                    'clear_filters' => __( 'Clear filters', 'disciple_tools' ),
                    'active_filters' => __( 'Filters', 'disciple_tools' ),
                    'stage_count'  => __( '%s stage', 'disciple_tools' ),
                    'stages_count' => __( '%s stages', 'disciple_tools' ),
                    'a_to_z' => __( 'A-Z', 'disciple_tools' ),
                    'z_to_a' => __( 'Z-A', 'disciple_tools' ),
                    'oldest_first' => __( 'Oldest first', 'disciple_tools' ),
                    'newest_first' => __( 'Newest first', 'disciple_tools' ),
                    'upload_message' => __( 'Select and upload a file.', 'disciple_tools' ),
                    'invalid_json' => __( 'JSON invalid. Please select a valid JSON file.', 'disciple_tools' ),
                    'upload_json' => __( 'Upload Your Own', 'disciple_tools' ),
                    'import_failed' => __( 'Failed to import journey data', 'disciple_tools' ),
                    'import_journeys' => __( 'Import Journeys', 'disciple_tools' ),
                    'select_preset' => __( 'Please select a preset to import.', 'disciple_tools' ),
                    'invalid_journey_shape' => __( 'The file does not contain a valid journey.', 'disciple_tools' ),
                    'missing_name' => __( 'The file is missing the required name field.', 'disciple_tools' ),
                    /* translators: %s: name of a field in the imported JSON file */
                    'invalid_list_field' => __( 'The %s field must be a list.', 'disciple_tools' ),
                    'invalid_stage' => __( 'Each stage must be an object.', 'disciple_tools' ),
                    'stages' => __( 'Stages', 'disciple_tools' ),
                    'categories' => __( 'Categories', 'disciple_tools' ),
                ],
                'fields' => $journey_fields,
                'rest_endpoint' => trailingslashit( rest_url( 'dt-journeys/v1/' ) ),
                'base_url' => trailingslashit( site_url( '/admin/journeys/' ) ),
                'role_options' => $role_labels,
                'category_options' => $category_labels,
                'presets' => $presets,
            ] );
        }
        if ( get_query_var( 'dt_journey' ) ) {

            wp_enqueue_script( 'sortablejs', 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.7/Sortable.min.js', [], null, true );

            wp_enqueue_script( 'journey_details_js', plugin_dir_url( __FILE__ ) . 'templates/journey-details.js', [ 'sortablejs' ], '1.0', true );

            $post_settings = DT_Posts::get_post_settings( 'journeys' );
            $journey_fields = isset( $post_settings['fields'] ) ? $post_settings['fields'] : [];

            wp_localize_script( 'journey_details_js', 'journey_details_js', [
                'translations' => [
                    'edit' => __( 'Edit Journey', 'disciple_tools' ),
                    'details' => __( 'Journey Details', 'disciple_tools' ),
                    'save' => __( 'Save Journey', 'disciple_tools' ),
                    'delete_journey' => __( 'Delete Journey', 'disciple_tools' ),
                    'delete_journey_confirmation' => __( 'Are you sure you want to delete this journey? All of its stages will also be deleted.', 'disciple_tools' ),
                    'delete_stage' => __( 'Delete Stage', 'disciple_tools' ),
                    'delete_stage_confirmation' => __( 'Are you sure you want to delete this stage? This action cannot be undone.', 'disciple_tools' ),
                ],
                'fields' => $journey_fields,
                'rest_endpoint' => trailingslashit( rest_url( 'dt-journeys/v1/' ) ),
                'base_url' => trailingslashit( site_url( '/admin/journeys/' ) ),
                'journeyId' => get_query_var( 'dt_journey_id' ),
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'stage_sort_nonce' )
            ] );
        }
    }

    public function script_attributes( $attributes ) {
        if ( isset( $attributes['id'] ) && $attributes['id'] === 'journeys_table-js' ) {
            $attributes['type'] = 'module';
        }
        return $attributes;
    }

    /**
     * Filters the array of row meta for each/specific plugin in the Plugins list table.
     * Appends additional links below each/specific plugin on the plugins page.
     */
    public function plugin_description_links( $links_array, $plugin_file_name, $plugin_data, $status ) {
        if ( strpos( $plugin_file_name, basename( __FILE__ ) ) ) {
            // You can still use `array_unshift()` to add links at the beginning.

            $links_array[] = '<a href="https://disciple.tools">Disciple.Tools Community</a>'; // @todo replace with your links.
            // @todo add other links here
        }

        return $links_array;
    }

    /**
     * Method that runs only when the plugin is activated.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public static function activation() {
        // Force Disciple.Tools to re-apply role capabilities on the next load so
        // the journeys/journey_stages access capabilities are granted to existing
        // roles (e.g. admins, multipliers) without waiting for a theme roles bump.
        delete_option( 'dt_roles_number' );

        // Add the routing rules and flush so they work immediately upon activation
        self::add_rewrite_rules();
        flush_rewrite_rules();
    }

    /**
     * Method that runs only when the plugin is deactivated.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public static function deactivation() {
        // add functions here that need to happen on deactivation
        delete_option( 'dismissed-dt-journeys' );
        flush_rewrite_rules();
    }

    /**
     * Loads the translation files.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public function i18n() {
        $domain = 'dt-journeys';
        load_plugin_textdomain( $domain, false, trailingslashit( dirname( plugin_basename( __FILE__ ) ) ). 'languages' );
    }

    /**
     * Magic method to output a string if trying to use the object as a string.
     *
     * @since  0.1
     * @access public
     * @return string
     */
    public function __toString() {
        return 'dt-journeys';
    }

    /**
     * Magic method to keep the object from being cloned.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public function __clone() {
        _doing_it_wrong( __FUNCTION__, 'Whoah, partner!', '0.1' );
    }

    /**
     * Magic method to keep the object from being unserialized.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public function __wakeup() {
        _doing_it_wrong( __FUNCTION__, 'Whoah, partner!', '0.1' );
    }

    /**
     * Magic method to prevent a fatal error when calling a method that doesn't exist.
     *
     * @param string $method
     * @param array $args
     * @return null
     * @since  0.1
     * @access public
     */
    public function __call( $method = '', $args = array() ) {
        _doing_it_wrong( 'dt_journeys::' . esc_html( $method ), 'Method does not exist.', '0.1' );
        unset( $method, $args );
        return null;
    }
}


// Register activation hook.
register_activation_hook( __FILE__, [ 'Dt_Journeys', 'activation' ] );
register_deactivation_hook( __FILE__, [ 'Dt_Journeys', 'deactivation' ] );


if ( ! function_exists( 'dt_journeys_hook_admin_notice' ) ) {
    function dt_journeys_hook_admin_notice() {
        global $dt_journeys_required_dt_theme_version;
        $wp_theme = wp_get_theme();
        $current_version = $wp_theme->version;
        $message = "'Disciple.Tools - Journeys' plugin requires 'Disciple.Tools' theme to work. Please activate 'Disciple.Tools' theme or make sure it is latest version.";
        if ( $wp_theme->get_template() === 'disciple-tools-theme' ){
            $message .= ' ' . sprintf( esc_html( 'Current Disciple.Tools version: %1$s, required version: %2$s' ), esc_html( $current_version ), esc_html( $dt_journeys_required_dt_theme_version ) );
        }
        // Check if it's been dismissed...
        if ( ! get_option( 'dismissed-dt-journeys', false ) ) { ?>
            <div class="notice notice-error notice-dt-journeys is-dismissible" data-notice="dt-journeys">
                <p><?php echo esc_html( $message );?></p>
            </div>
            <script>
                jQuery(function($) {
                    $( document ).on( 'click', '.notice-dt-journeys .notice-dismiss', function () {
                        $.ajax( ajaxurl, {
                            type: 'POST',
                            data: {
                                action: 'dismissed_notice_handler',
                                type: 'dt-journeys',
                                security: '<?php echo esc_html( wp_create_nonce( 'wp_rest_dismiss' ) ) ?>'
                            }
                        })
                    });
                });
            </script>
        <?php }
    }
}

/**
 * AJAX handler to store the state of dismissible notices.
 */
if ( !function_exists( 'dt_hook_ajax_notice_handler' ) ){
    function dt_hook_ajax_notice_handler(){
        check_ajax_referer( 'wp_rest_dismiss', 'security' );
        if ( isset( $_POST['type'] ) ){
            $type = sanitize_text_field( wp_unslash( $_POST['type'] ) );
            update_option( 'dismissed-' . $type, true );
        }
    }
}

/**
 * Check for plugin updates even when the active theme is not Disciple.Tools
 *
 * Below is the publicly hosted .json file that carries the version information. This file can be hosted
 * anywhere as long as it is publicly accessible. You can download the version file listed below and use it as
 * a template.
 * Also, see the instructions for version updating to understand the steps involved.
 * @see https://github.com/DiscipleTools/disciple-tools-version-control/wiki/How-to-Update-the-Starter-Plugin
 */
add_action( 'plugins_loaded', function (){
    if ( ( is_admin() || wp_doing_cron() ) && !( is_multisite() && class_exists( 'DT_Multisite' ) ) ){
        // Check for plugin updates
        if ( ! class_exists( 'Puc_v4_Factory' ) ) {
            if ( file_exists( get_template_directory() . '/dt-core/libraries/plugin-update-checker/plugin-update-checker.php' ) ){
                require( get_template_directory() . '/dt-core/libraries/plugin-update-checker/plugin-update-checker.php' );
            }
        }
        if ( class_exists( 'Puc_v4_Factory' ) ){
            Puc_v4_Factory::buildUpdateChecker(
                'https://raw.githubusercontent.com/cairocoder01/dt-journeys/master/version-control.json',
                __FILE__,
                'dt-journeys'
            );

        }
    }
} );