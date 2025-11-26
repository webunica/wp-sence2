<?php
/**
 * Connectivity tracker class
 * Handles JavaScript enqueuing and REST API endpoint for connectivity pings
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Tracker {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_tracker_script']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Enqueue tracker script on course pages
     */
    public function enqueue_tracker_script() {
        // Solo cargar en páginas de curso de Tutor LMS
        if (!function_exists('tutor') || !is_single()) {
            return;
        }

        global $post;
        if (!$post || get_post_type($post->ID) !== 'courses') {
            return;
        }

        // Verificar que el usuario esté logueado
        if (!is_user_logged_in()) {
            return;
        }

        $user_id = get_current_user_id();
        $course_id = $post->ID;

        // Verificar que el usuario esté inscrito en el curso
        if (!tutor_utils()->is_enrolled($course_id, $user_id)) {
            return;
        }

        // Determinar tipo de sesión (sync por defecto, async si se detecta)
        $session_type = 'sync';
        // Puedes añadir lógica aquí para detectar sesiones asíncronas

        wp_enqueue_script(
            'wp-sence-tracker',
            WP_SENCE_SIC_PLUGIN_URL . 'assets/js/tracker.js',
            [],
            WP_SENCE_SIC_VERSION,
            true
        );

        wp_localize_script('wp-sence-tracker', 'senceTrackerData', [
            'ajaxUrl' => rest_url('sence/v1/ping'),
            'nonce' => wp_create_nonce('sence_ping_nonce'),
            'userId' => $user_id,
            'courseId' => $course_id,
            'sessionType' => $session_type,
            'pingInterval' => 30 // segundos
        ]);
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        register_rest_route('sence/v1', '/ping', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_ping'],
            'permission_callback' => [$this, 'ping_permission_check'],
            'args' => [
                'user_id' => [
                    'required' => true,
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ],
                'course_id' => [
                    'required' => true,
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ],
                'session_type' => [
                    'required' => false,
                    'default' => 'sync',
                    'validate_callback' => function($param) {
                        return in_array($param, ['sync', 'async']);
                    }
                ],
                'nonce' => [
                    'required' => true
                ]
            ]
        ]);
    }

    /**
     * Permission check for ping endpoint
     */
    public function ping_permission_check($request) {
        $nonce = $request->get_param('nonce');

        if (!wp_verify_nonce($nonce, 'sence_ping_nonce')) {
            return new WP_Error(
                'invalid_nonce',
                __('Nonce inválido', 'wp-sence-sic'),
                ['status' => 403]
            );
        }

        // Verificar que el usuario esté logueado
        if (!is_user_logged_in()) {
            return new WP_Error(
                'not_logged_in',
                __('Usuario no autenticado', 'wp-sence-sic'),
                ['status' => 401]
            );
        }

        return true;
    }

    /**
     * Handle ping request
     */
    public function handle_ping($request) {
        $user_id = (int) $request->get_param('user_id');
        $course_id = (int) $request->get_param('course_id');
        $session_type = $request->get_param('session_type');

        // Verificar que el usuario actual coincida con el user_id
        if (get_current_user_id() !== $user_id) {
            return new WP_Error(
                'user_mismatch',
                __('Usuario no autorizado', 'wp-sence-sic'),
                ['status' => 403]
            );
        }

        // Verificar que el curso exista
        $course = get_post($course_id);
        if (!$course || $course->post_type !== 'courses') {
            return new WP_Error(
                'invalid_course',
                __('Curso no válido', 'wp-sence-sic'),
                ['status' => 400]
            );
        }

        // Verificar que el usuario esté inscrito
        if (!tutor_utils()->is_enrolled($course_id, $user_id)) {
            return new WP_Error(
                'not_enrolled',
                __('Usuario no inscrito en el curso', 'wp-sence-sic'),
                ['status' => 403]
            );
        }

        // Registrar el ping
        $db = WP_SENCE_SIC_Database::get_instance();
        $result = $db->record_ping($user_id, $course_id, $session_type);

        if ($result) {
            // Log del ping (opcional, solo en debug)
            if (defined('WP_DEBUG') && WP_DEBUG) {
                WP_SENCE_SIC_Logger::debug('Ping registrado', [
                    'user_id' => $user_id,
                    'course_id' => $course_id,
                    'session_type' => $session_type
                ]);
            }

            return new WP_REST_Response([
                'success' => true,
                'data' => [
                    'user_id' => $user_id,
                    'course_id' => $course_id,
                    'session_type' => $session_type,
                    'timestamp' => current_time('mysql')
                ]
            ], 200);
        }

        return new WP_Error(
            'ping_failed',
            __('Error al registrar ping', 'wp-sence-sic'),
            ['status' => 500]
        );
    }

    /**
     * Get connectivity summary for a user and course
     */
    public static function get_connectivity_summary($user_id, $course_id) {
        $db = WP_SENCE_SIC_Database::get_instance();
        $total_seconds = $db->get_total_connectivity($user_id, $course_id);

        return [
            'total_seconds' => $total_seconds,
            'total_minutes' => round($total_seconds / 60, 2),
            'total_hours' => round($total_seconds / 3600, 2)
        ];
    }
}
