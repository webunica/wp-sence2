<?php
/**
 * Cron management class
 * Handles scheduled tasks for SENCE submissions
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Cron {

    private static $instance = null;

    const DAILY_SEND_HOOK = 'wp_sence_sic_daily_send';
    const RETRY_HOOK = 'wp_sence_sic_process_retries';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action(self::DAILY_SEND_HOOK, [$this, 'daily_send']);
        add_action(self::RETRY_HOOK, [$this, 'process_retries']);
    }

    /**
     * Schedule cron events
     */
    public static function schedule_events($time = null, $timezone = null) {
        if (!$time) {
            $settings = WP_SENCE_SIC_Settings::get_all();
            $time = $settings['cron_time'] ?? '22:15';
            $timezone = $settings['timezone'] ?? 'America/Santiago';
        }

        // Desagendar eventos existentes
        self::unschedule_events();

        // Calcular timestamp para la hora configurada
        $tz = new DateTimeZone($timezone);
        $datetime = new DateTime('now', $tz);

        list($hour, $minute) = explode(':', $time);
        $datetime->setTime((int)$hour, (int)$minute, 0);

        // Si ya pasó la hora de hoy, programar para mañana
        $now = new DateTime('now', $tz);
        if ($datetime <= $now) {
            $datetime->modify('+1 day');
        }

        $timestamp = $datetime->getTimestamp();

        // Agendar envío diario
        if (!wp_next_scheduled(self::DAILY_SEND_HOOK)) {
            wp_schedule_event($timestamp, 'daily', self::DAILY_SEND_HOOK);

            WP_SENCE_SIC_Logger::info('Cron diario agendado', [
                'time' => $time,
                'timezone' => $timezone,
                'next_run' => $datetime->format('Y-m-d H:i:s')
            ]);
        }

        // Agendar procesamiento de reintentos cada hora
        if (!wp_next_scheduled(self::RETRY_HOOK)) {
            wp_schedule_event(time(), 'hourly', self::RETRY_HOOK);

            WP_SENCE_SIC_Logger::info('Cron de reintentos agendado', [
                'interval' => 'hourly'
            ]);
        }
    }

    /**
     * Unschedule cron events
     */
    public static function unschedule_events() {
        $timestamp = wp_next_scheduled(self::DAILY_SEND_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::DAILY_SEND_HOOK);
        }

        $timestamp = wp_next_scheduled(self::RETRY_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::RETRY_HOOK);
        }
    }

    /**
     * Daily send task
     */
    public function daily_send() {
        WP_SENCE_SIC_Logger::info('Iniciando envío diario programado');

        // Verificar credenciales
        if (!WP_SENCE_SIC_Settings::has_credentials()) {
            WP_SENCE_SIC_Logger::error('Envío cancelado: credenciales no configuradas');
            return;
        }

        // Obtener todos los cursos con códigos SIC configurados
        $courses = get_posts([
            'post_type' => 'courses',
            'posts_per_page' => -1,
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => '_sence_codigo_oferta',
                    'compare' => 'EXISTS'
                ],
                [
                    'key' => '_sence_codigo_grupo',
                    'compare' => 'EXISTS'
                ]
            ]
        ]);

        if (empty($courses)) {
            WP_SENCE_SIC_Logger::warning('No hay cursos con códigos SIC configurados');
            return;
        }

        $builder = WP_SENCE_SIC_Payload_Builder::get_instance();
        $queue = WP_SENCE_SIC_Queue::get_instance();

        $queued = 0;
        $errors = 0;

        foreach ($courses as $course) {
            // Construir payload
            $payload = $builder->build_course_payload($course->ID);

            if (is_wp_error($payload)) {
                WP_SENCE_SIC_Logger::warning('Error al construir payload', [
                    'course_id' => $course->ID,
                    'error' => $payload->get_error_message()
                ]);
                $errors++;
                continue;
            }

            // Agregar a cola
            $queue_id = $queue->add($course->ID, $payload);

            if ($queue_id) {
                $queued++;
                WP_SENCE_SIC_Logger::info('Curso agregado a cola', [
                    'course_id' => $course->ID,
                    'queue_id' => $queue_id
                ]);
            } else {
                $errors++;
            }
        }

        WP_SENCE_SIC_Logger::info('Construcción de payloads completada', [
            'total_courses' => count($courses),
            'queued' => $queued,
            'errors' => $errors
        ]);

        // Procesar cola
        $processed = $queue->process_pending();

        WP_SENCE_SIC_Logger::info('Envío diario completado', [
            'processed' => $processed
        ]);
    }

    /**
     * Process retries task
     */
    public function process_retries() {
        $queue = WP_SENCE_SIC_Queue::get_instance();
        $processed = $queue->process_retries();

        if ($processed > 0) {
            WP_SENCE_SIC_Logger::info('Reintentos procesados por cron', [
                'count' => $processed
            ]);
        }
    }

    /**
     * Get next scheduled run
     */
    public static function get_next_scheduled() {
        $timestamp = wp_next_scheduled(self::DAILY_SEND_HOOK);

        if (!$timestamp) {
            return null;
        }

        $settings = WP_SENCE_SIC_Settings::get_all();
        $timezone = $settings['timezone'] ?? 'America/Santiago';

        $datetime = new DateTime('@' . $timestamp);
        $datetime->setTimezone(new DateTimeZone($timezone));

        return [
            'timestamp' => $timestamp,
            'datetime' => $datetime->format('Y-m-d H:i:s'),
            'human' => human_time_diff($timestamp, current_time('timestamp'))
        ];
    }

    /**
     * Manual trigger for testing
     */
    public static function trigger_now() {
        $instance = self::get_instance();
        $instance->daily_send();
    }
}
