<?php
/**
 * API Client for SENCE SIC Gestor Intermedio
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_API_Client {

    private static $instance = null;
    private $base_url;
    private $token;
    private $rut_otec;
    private $timeout = 30;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_credentials();
    }

    /**
     * Load credentials from settings
     */
    private function load_credentials() {
        $settings = WP_SENCE_SIC_Settings::get_all();
        $this->base_url = rtrim($settings['base_url'], '/');
        $this->token = $settings['token_uuid'];
        $this->rut_otec = $settings['rut_otec'];
    }

    /**
     * Test connection with SENCE API (GET historialEnvios)
     */
    public function test_connection() {
        $this->load_credentials();

        if (empty($this->base_url) || empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Credenciales incompletas',
                'http_code' => null
            ];
        }

        $endpoint = $this->base_url . '/historialEnvios';

        $response = wp_remote_get($endpoint, [
            'timeout' => $this->timeout,
            'headers' => $this->get_headers()
        ]);

        return $this->parse_response($response, 'Test de conexión');
    }

    /**
     * Send course data to SENCE API
     */
    public function send_course_data($payload) {
        $this->load_credentials();

        if (empty($this->base_url) || empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Credenciales incompletas',
                'http_code' => null,
                'response_body' => null
            ];
        }

        $endpoint = $this->base_url . '/enviarDatos';

        WP_SENCE_SIC_Logger::info('Enviando datos a SENCE', [
            'endpoint' => $endpoint,
            'payload_size' => strlen(json_encode($payload))
        ]);

        $response = wp_remote_post($endpoint, [
            'timeout' => $this->timeout,
            'headers' => $this->get_headers(),
            'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ]);

        $result = $this->parse_response($response, 'Envío de datos');

        // Log del resultado (sin incluir el token completo)
        WP_SENCE_SIC_Logger::info('Respuesta de SENCE', [
            'success' => $result['success'],
            'http_code' => $result['http_code'],
            'message' => $result['message']
        ]);

        return $result;
    }

    /**
     * Get request headers
     */
    private function get_headers() {
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $this->token,
            'X-RUT-OTEC' => $this->rut_otec
        ];
    }

    /**
     * Parse HTTP response
     */
    private function parse_response($response, $context = '') {
        if (is_wp_error($response)) {
            WP_SENCE_SIC_Logger::error('Error de conexión', [
                'context' => $context,
                'error' => $response->get_error_message()
            ]);

            return [
                'success' => false,
                'message' => 'Error de conexión: ' . $response->get_error_message(),
                'http_code' => null,
                'response_body' => null
            ];
        }

        $http_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        // Intentar decodificar JSON
        $decoded_body = json_decode($body, true);

        // Determinar si fue exitoso
        $success = $http_code >= 200 && $http_code < 300;

        // Extraer mensaje de respuesta
        $message = '';
        if ($decoded_body && isset($decoded_body['message'])) {
            $message = $decoded_body['message'];
        } elseif ($decoded_body && isset($decoded_body['error'])) {
            $message = $decoded_body['error'];
        } else {
            $message = wp_remote_retrieve_response_message($response);
        }

        return [
            'success' => $success,
            'message' => $message,
            'http_code' => $http_code,
            'response_body' => $body,
            'response_data' => $decoded_body
        ];
    }

    /**
     * Get history of submissions
     */
    public function get_submission_history($limit = 10) {
        $this->load_credentials();

        if (empty($this->base_url) || empty($this->token)) {
            return [
                'success' => false,
                'message' => 'Credenciales incompletas',
                'data' => []
            ];
        }

        $endpoint = $this->base_url . '/historialEnvios';

        if ($limit) {
            $endpoint .= '?limit=' . intval($limit);
        }

        $response = wp_remote_get($endpoint, [
            'timeout' => $this->timeout,
            'headers' => $this->get_headers()
        ]);

        $result = $this->parse_response($response, 'Historial de envíos');

        if ($result['success'] && isset($result['response_data']['data'])) {
            $result['data'] = $result['response_data']['data'];
        } else {
            $result['data'] = [];
        }

        return $result;
    }

    /**
     * Mask token for logging (show only first and last 4 chars)
     */
    public static function mask_token($token) {
        if (strlen($token) <= 8) {
            return '****';
        }
        return substr($token, 0, 4) . '...' . substr($token, -4);
    }
}
