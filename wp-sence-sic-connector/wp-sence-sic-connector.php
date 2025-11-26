<?php
/**
 * Plugin Name: WP SENCE SIC Connector
 * Plugin URI: https://github.com/webunica/wp-sence-sic-connector
 * Description: Connector para envío de datos de conectividad y avance de alumnos desde Tutor LMS al Gestor Intermedio de SENCE (SIC)
 * Version: 1.0.0
 * Author: WebUnica
 * Author URI: https://webunica.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-sence-sic
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WP_SENCE_SIC_VERSION', '1.0.0');
define('WP_SENCE_SIC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WP_SENCE_SIC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WP_SENCE_SIC_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class WP_SENCE_SIC_Connector {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function load_dependencies() {
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-database.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-settings.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-tracker.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-metaboxes.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-payload-builder.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-api-client.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-queue.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-cron.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-admin.php';
        require_once WP_SENCE_SIC_PLUGIN_DIR . 'includes/class-logger.php';
    }

    private function init_hooks() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);

        add_action('plugins_loaded', [$this, 'init']);
    }

    public function init() {
        // Check if Tutor LMS is active
        if (!function_exists('tutor')) {
            add_action('admin_notices', [$this, 'tutor_lms_missing_notice']);
            return;
        }

        // Initialize components
        WP_SENCE_SIC_Database::get_instance();
        WP_SENCE_SIC_Settings::get_instance();
        WP_SENCE_SIC_Tracker::get_instance();
        WP_SENCE_SIC_Metaboxes::get_instance();
        WP_SENCE_SIC_Queue::get_instance();
        WP_SENCE_SIC_Cron::get_instance();
        WP_SENCE_SIC_Admin::get_instance();
        WP_SENCE_SIC_Logger::get_instance();
    }

    public function activate() {
        WP_SENCE_SIC_Database::create_tables();
        WP_SENCE_SIC_Cron::schedule_events();

        // Set default options
        if (!get_option('wp_sence_sic_settings')) {
            update_option('wp_sence_sic_settings', [
                'rut_otec' => '',
                'token_uuid' => '',
                'base_url' => '',
                'id_sistema' => '1350',
                'cron_time' => '22:15',
                'timezone' => 'America/Santiago'
            ]);
        }

        flush_rewrite_rules();
    }

    public function deactivate() {
        WP_SENCE_SIC_Cron::unschedule_events();
        flush_rewrite_rules();
    }

    public function tutor_lms_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><strong><?php _e('WP SENCE SIC Connector', 'wp-sence-sic'); ?>:</strong>
            <?php _e('Este plugin requiere que Tutor LMS esté instalado y activado.', 'wp-sence-sic'); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
function wp_sence_sic_connector() {
    return WP_SENCE_SIC_Connector::get_instance();
}

// Start the plugin
wp_sence_sic_connector();
