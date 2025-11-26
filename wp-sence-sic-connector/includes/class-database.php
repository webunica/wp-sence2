<?php
/**
 * Database management class
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Database {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Constructor vacío, las tablas se crean en la activación
    }

    public static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // Tabla de conectividad
        $connectivity_table = $wpdb->prefix . 'sence_connectivity';
        $sql_connectivity = "CREATE TABLE IF NOT EXISTS $connectivity_table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            course_id bigint(20) UNSIGNED NOT NULL,
            date_ymd date NOT NULL,
            seconds_total bigint(20) UNSIGNED DEFAULT 0,
            seconds_async bigint(20) UNSIGNED DEFAULT 0,
            seconds_sync bigint(20) UNSIGNED DEFAULT 0,
            last_ping_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_course_date (user_id, course_id, date_ymd),
            KEY user_id (user_id),
            KEY course_id (course_id),
            KEY date_ymd (date_ymd)
        ) $charset_collate;";

        dbDelta($sql_connectivity);

        // Tabla de cola de envíos
        $queue_table = $wpdb->prefix . 'sence_queue';
        $sql_queue = "CREATE TABLE IF NOT EXISTS $queue_table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id bigint(20) UNSIGNED NOT NULL,
            payload longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            retry_count int(11) DEFAULT 0,
            max_retries int(11) DEFAULT 3,
            http_code int(11) DEFAULT NULL,
            response_body longtext DEFAULT NULL,
            error_message text DEFAULT NULL,
            next_retry_at datetime DEFAULT NULL,
            sent_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY course_id (course_id),
            KEY status (status),
            KEY next_retry_at (next_retry_at)
        ) $charset_collate;";

        dbDelta($sql_queue);

        // Tabla de logs
        $logs_table = $wpdb->prefix . 'sence_logs';
        $sql_logs = "CREATE TABLE IF NOT EXISTS $logs_table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            level varchar(20) NOT NULL,
            message text NOT NULL,
            context longtext DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY created_at (created_at)
        ) $charset_collate;";

        dbDelta($sql_logs);

        // Tabla para tracking de porcentajes enviados (evitar que disminuyan)
        $progress_table = $wpdb->prefix . 'sence_progress_tracking';
        $sql_progress = "CREATE TABLE IF NOT EXISTS $progress_table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            course_id bigint(20) UNSIGNED NOT NULL,
            last_sent_percentage decimal(5,2) DEFAULT 0,
            last_sent_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_course (user_id, course_id)
        ) $charset_collate;";

        dbDelta($sql_progress);

        update_option('wp_sence_sic_db_version', WP_SENCE_SIC_VERSION);
    }

    /**
     * Record connectivity ping
     */
    public function record_ping($user_id, $course_id, $session_type = 'sync') {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_connectivity';
        $date_ymd = current_time('Y-m-d');
        $now = current_time('mysql');

        // Incrementar 30 segundos (intervalo del ping)
        $seconds_field = $session_type === 'async' ? 'seconds_async' : 'seconds_sync';

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE user_id = %d AND course_id = %d AND date_ymd = %s",
            $user_id, $course_id, $date_ymd
        ));

        if ($exists) {
            // Actualizar registro existente
            $wpdb->query($wpdb->prepare(
                "UPDATE $table
                SET seconds_total = seconds_total + 30,
                    $seconds_field = $seconds_field + 30,
                    last_ping_at = %s
                WHERE user_id = %d AND course_id = %d AND date_ymd = %s",
                $now, $user_id, $course_id, $date_ymd
            ));
        } else {
            // Crear nuevo registro
            $wpdb->insert($table, [
                'user_id' => $user_id,
                'course_id' => $course_id,
                'date_ymd' => $date_ymd,
                'seconds_total' => 30,
                'seconds_async' => $session_type === 'async' ? 30 : 0,
                'seconds_sync' => $session_type === 'sync' ? 30 : 0,
                'last_ping_at' => $now
            ]);
        }

        return true;
    }

    /**
     * Get connectivity data for a user and course
     */
    public function get_connectivity($user_id, $course_id, $start_date = null, $end_date = null) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_connectivity';

        $where = $wpdb->prepare("WHERE user_id = %d AND course_id = %d", $user_id, $course_id);

        if ($start_date) {
            $where .= $wpdb->prepare(" AND date_ymd >= %s", $start_date);
        }

        if ($end_date) {
            $where .= $wpdb->prepare(" AND date_ymd <= %s", $end_date);
        }

        return $wpdb->get_results("SELECT * FROM $table $where ORDER BY date_ymd DESC");
    }

    /**
     * Get total connectivity seconds for a user and course
     */
    public function get_total_connectivity($user_id, $course_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_connectivity';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(seconds_total) FROM $table WHERE user_id = %d AND course_id = %d",
            $user_id, $course_id
        ));
    }

    /**
     * Get last sent percentage for a user and course
     */
    public function get_last_sent_percentage($user_id, $course_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_progress_tracking';

        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT last_sent_percentage FROM $table WHERE user_id = %d AND course_id = %d",
            $user_id, $course_id
        ));

        return $result !== null ? (float) $result : 0;
    }

    /**
     * Update last sent percentage
     */
    public function update_last_sent_percentage($user_id, $course_id, $percentage) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_progress_tracking';
        $now = current_time('mysql');

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE user_id = %d AND course_id = %d",
            $user_id, $course_id
        ));

        if ($exists) {
            $wpdb->update(
                $table,
                [
                    'last_sent_percentage' => $percentage,
                    'last_sent_at' => $now
                ],
                ['user_id' => $user_id, 'course_id' => $course_id]
            );
        } else {
            $wpdb->insert($table, [
                'user_id' => $user_id,
                'course_id' => $course_id,
                'last_sent_percentage' => $percentage,
                'last_sent_at' => $now
            ]);
        }
    }
}
