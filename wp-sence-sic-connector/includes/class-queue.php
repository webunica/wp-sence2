<?php
/**
 * Queue management class
 * Handles queueing and retry logic for SENCE submissions
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Queue {

    private static $instance = null;

    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Hook para procesar reintentos
        add_action('wp_sence_sic_process_retries', [$this, 'process_retries']);
    }

    /**
     * Add item to queue
     */
    public function add($course_id, $payload, $max_retries = 3) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';

        $result = $wpdb->insert($table, [
            'course_id' => $course_id,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => self::STATUS_PENDING,
            'retry_count' => 0,
            'max_retries' => $max_retries,
            'created_at' => current_time('mysql')
        ]);

        if ($result) {
            $queue_id = $wpdb->insert_id;

            WP_SENCE_SIC_Logger::info('Item agregado a cola', [
                'queue_id' => $queue_id,
                'course_id' => $course_id
            ]);

            return $queue_id;
        }

        return false;
    }

    /**
     * Process pending items in queue
     */
    public function process_pending() {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';

        // Obtener items pendientes
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table
            WHERE status = %s
            ORDER BY created_at ASC
            LIMIT 10",
            self::STATUS_PENDING
        ));

        if (empty($items)) {
            WP_SENCE_SIC_Logger::debug('No hay items pendientes en la cola');
            return 0;
        }

        $processed = 0;

        foreach ($items as $item) {
            $this->process_item($item);
            $processed++;
        }

        return $processed;
    }

    /**
     * Process a single queue item
     */
    private function process_item($item) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';
        $payload = json_decode($item->payload, true);

        WP_SENCE_SIC_Logger::info('Procesando item de cola', [
            'queue_id' => $item->id,
            'course_id' => $item->course_id,
            'retry_count' => $item->retry_count
        ]);

        // Enviar a SENCE
        $api = WP_SENCE_SIC_API_Client::get_instance();
        $result = $api->send_course_data($payload);

        if ($result['success']) {
            // Actualizar porcentajes enviados
            $this->update_sent_percentages($payload);

            // Marcar como enviado
            $wpdb->update($table, [
                'status' => self::STATUS_SENT,
                'http_code' => $result['http_code'],
                'response_body' => $result['response_body'],
                'sent_at' => current_time('mysql')
            ], ['id' => $item->id]);

            WP_SENCE_SIC_Logger::info('Item enviado exitosamente', [
                'queue_id' => $item->id,
                'http_code' => $result['http_code']
            ]);

        } else {
            // Error en el envío
            $retry_count = $item->retry_count + 1;

            if ($retry_count >= $item->max_retries) {
                // Máximo de reintentos alcanzado
                $wpdb->update($table, [
                    'status' => self::STATUS_FAILED,
                    'retry_count' => $retry_count,
                    'http_code' => $result['http_code'],
                    'response_body' => $result['response_body'],
                    'error_message' => $result['message']
                ], ['id' => $item->id]);

                WP_SENCE_SIC_Logger::error('Item falló después de máximos reintentos', [
                    'queue_id' => $item->id,
                    'retry_count' => $retry_count,
                    'error' => $result['message']
                ]);

            } else {
                // Programar reintento con backoff exponencial
                $next_retry = $this->calculate_next_retry($retry_count);

                $wpdb->update($table, [
                    'retry_count' => $retry_count,
                    'http_code' => $result['http_code'],
                    'response_body' => $result['response_body'],
                    'error_message' => $result['message'],
                    'next_retry_at' => $next_retry
                ], ['id' => $item->id]);

                WP_SENCE_SIC_Logger::warning('Item falló, programando reintento', [
                    'queue_id' => $item->id,
                    'retry_count' => $retry_count,
                    'next_retry_at' => $next_retry,
                    'error' => $result['message']
                ]);
            }
        }
    }

    /**
     * Calculate next retry time with exponential backoff
     * Retry 1: 5 minutos
     * Retry 2: 15 minutos (5 * 3)
     * Retry 3: 45 minutos (15 * 3)
     */
    private function calculate_next_retry($retry_count) {
        $base_delay = 5; // minutos
        $multiplier = 3;

        $delay_minutes = $base_delay * pow($multiplier, $retry_count - 1);

        return date('Y-m-d H:i:s', strtotime("+{$delay_minutes} minutes"));
    }

    /**
     * Process retries
     */
    public function process_retries() {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';
        $now = current_time('mysql');

        // Obtener items que necesitan reintento
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table
            WHERE status = %s
            AND next_retry_at IS NOT NULL
            AND next_retry_at <= %s
            ORDER BY next_retry_at ASC
            LIMIT 10",
            self::STATUS_PENDING,
            $now
        ));

        if (empty($items)) {
            return 0;
        }

        $processed = 0;

        foreach ($items as $item) {
            $this->process_item($item);
            $processed++;
        }

        WP_SENCE_SIC_Logger::info('Reintentos procesados', ['count' => $processed]);

        return $processed;
    }

    /**
     * Retry failed items
     */
    public function retry_failed($queue_id = null) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';

        if ($queue_id) {
            // Reintentar un item específico
            $item = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table WHERE id = %d AND status = %s",
                $queue_id,
                self::STATUS_FAILED
            ));

            if (!$item) {
                return false;
            }

            // Resetear y marcar como pendiente
            $wpdb->update($table, [
                'status' => self::STATUS_PENDING,
                'retry_count' => 0,
                'next_retry_at' => null,
                'error_message' => null
            ], ['id' => $queue_id]);

            $this->process_item($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $queue_id)));

            return true;

        } else {
            // Reintentar todos los fallidos
            $items = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE status = %s ORDER BY created_at DESC LIMIT 10",
                self::STATUS_FAILED
            ));

            foreach ($items as $item) {
                $wpdb->update($table, [
                    'status' => self::STATUS_PENDING,
                    'retry_count' => 0,
                    'next_retry_at' => null,
                    'error_message' => null
                ], ['id' => $item->id]);

                $this->process_item($wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $item->id)));
            }

            return count($items);
        }
    }

    /**
     * Update sent percentages to prevent decrease
     */
    private function update_sent_percentages($payload) {
        if (!isset($payload['alumnos']) || !is_array($payload['alumnos'])) {
            return;
        }

        $db = WP_SENCE_SIC_Database::get_instance();
        $course_id = null;

        foreach ($payload['alumnos'] as $alumno) {
            if (!isset($alumno['rut']) || !isset($alumno['porcentajeAvance'])) {
                continue;
            }

            // Obtener user_id por RUT
            $user = $this->get_user_by_rut($alumno['rut']);
            if (!$user) {
                continue;
            }

            // Si no tenemos course_id, buscarlo (debería estar en el payload pero por si acaso)
            if (!$course_id && isset($payload['codigoOferta'])) {
                $course_id = $this->get_course_by_codigo($payload['codigoOferta']);
            }

            if ($course_id) {
                $db->update_last_sent_percentage(
                    $user->ID,
                    $course_id,
                    $alumno['porcentajeAvance']
                );
            }
        }
    }

    /**
     * Get user by RUT
     */
    private function get_user_by_rut($rut) {
        $users = get_users([
            'meta_key' => 'sence_rut',
            'meta_value' => $rut,
            'number' => 1
        ]);

        if (empty($users)) {
            // Intentar con meta key alternativa
            $users = get_users([
                'meta_key' => 'rut',
                'meta_value' => $rut,
                'number' => 1
            ]);
        }

        return !empty($users) ? $users[0] : null;
    }

    /**
     * Get course by codigo oferta
     */
    private function get_course_by_codigo($codigo_oferta) {
        $courses = get_posts([
            'post_type' => 'courses',
            'meta_key' => '_sence_codigo_oferta',
            'meta_value' => $codigo_oferta,
            'posts_per_page' => 1,
            'fields' => 'ids'
        ]);

        return !empty($courses) ? $courses[0] : null;
    }

    /**
     * Get queue statistics
     */
    public function get_stats() {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';

        return [
            'pending' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s", self::STATUS_PENDING)),
            'sent' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s", self::STATUS_SENT)),
            'failed' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s", self::STATUS_FAILED)),
            'total' => $wpdb->get_var("SELECT COUNT(*) FROM $table")
        ];
    }

    /**
     * Get queue items
     */
    public function get_items($status = null, $limit = 50, $offset = 0) {
        global $wpdb;

        $table = $wpdb->prefix . 'sence_queue';

        $where = '';
        if ($status) {
            $where = $wpdb->prepare("WHERE status = %s", $status);
        }

        $sql = "SELECT * FROM $table $where ORDER BY created_at DESC LIMIT %d OFFSET %d";

        return $wpdb->get_results($wpdb->prepare($sql, $limit, $offset));
    }
}
