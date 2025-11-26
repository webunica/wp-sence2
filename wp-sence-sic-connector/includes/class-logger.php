<?php
/**
 * Logger class for SENCE SIC operations
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Logger {

    private static $instance = null;

    const LEVEL_DEBUG = 'debug';
    const LEVEL_INFO = 'info';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR = 'error';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Log a debug message
     */
    public static function debug($message, $context = []) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            self::log(self::LEVEL_DEBUG, $message, $context);
        }
    }

    /**
     * Log an info message
     */
    public static function info($message, $context = []) {
        self::log(self::LEVEL_INFO, $message, $context);
    }

    /**
     * Log a warning message
     */
    public static function warning($message, $context = []) {
        self::log(self::LEVEL_WARNING, $message, $context);
    }

    /**
     * Log an error message
     */
    public static function error($message, $context = []) {
        self::log(self::LEVEL_ERROR, $message, $context);
    }

    /**
     * Main log method
     */
    private static function log($level, $message, $context = []) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_logs';

        // Sanitizar contexto para evitar tokens completos
        if (isset($context['token'])) {
            $context['token'] = WP_SENCE_SIC_API_Client::mask_token($context['token']);
        }
        if (isset($context['headers']['Authorization'])) {
            $context['headers']['Authorization'] = 'Bearer ****';
        }

        $context_json = !empty($context) ? json_encode($context, JSON_UNESCAPED_UNICODE) : null;

        $wpdb->insert($table, [
            'level' => $level,
            'message' => $message,
            'context' => $context_json,
            'created_at' => current_time('mysql')
        ]);

        // También loguear en el error log de WordPress si es error
        if ($level === self::LEVEL_ERROR) {
            error_log('[WP SENCE SIC] ' . $message . ' | Context: ' . $context_json);
        }
    }

    /**
     * Get recent logs
     */
    public static function get_logs($level = null, $limit = 100, $offset = 0) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_logs';

        $where = '';
        if ($level) {
            $where = $wpdb->prepare("WHERE level = %s", $level);
        }

        $sql = "SELECT * FROM $table $where ORDER BY created_at DESC LIMIT %d OFFSET %d";

        return $wpdb->get_results($wpdb->prepare($sql, $limit, $offset));
    }

    /**
     * Get log count by level
     */
    public static function get_log_count($level = null) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_logs';

        if ($level) {
            return $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE level = %s",
                $level
            ));
        }

        return $wpdb->get_var("SELECT COUNT(*) FROM $table");
    }

    /**
     * Clear old logs (older than X days)
     */
    public static function clear_old_logs($days = 30) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_logs';

        $date_limit = date('Y-m-d H:i:s', strtotime("-$days days"));

        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE created_at < %s",
            $date_limit
        ));

        self::info("Logs antiguos eliminados", ['deleted_count' => $deleted, 'days' => $days]);

        return $deleted;
    }

    /**
     * Clear all logs
     */
    public static function clear_all_logs() {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_logs';

        return $wpdb->query("TRUNCATE TABLE $table");
    }
}
