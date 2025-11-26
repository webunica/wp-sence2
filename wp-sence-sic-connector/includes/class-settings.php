<?php
/**
 * Settings management class
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Settings {

    private static $instance = null;
    private $option_name = 'wp_sence_sic_settings';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function register_settings() {
        register_setting('wp_sence_sic_settings_group', $this->option_name, [
            'sanitize_callback' => [$this, 'sanitize_settings']
        ]);

        // Sección de credenciales
        add_settings_section(
            'wp_sence_sic_credentials',
            __('Credenciales SENCE', 'wp-sence-sic'),
            [$this, 'credentials_section_callback'],
            'wp-sence-sic-settings'
        );

        add_settings_field(
            'rut_otec',
            __('RUT OTEC', 'wp-sence-sic'),
            [$this, 'text_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_credentials',
            ['field' => 'rut_otec', 'placeholder' => '12345678-9']
        );

        add_settings_field(
            'token_uuid',
            __('Token UUID', 'wp-sence-sic'),
            [$this, 'text_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_credentials',
            ['field' => 'token_uuid', 'placeholder' => 'XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX', 'class' => 'regular-text']
        );

        add_settings_field(
            'base_url',
            __('URL Gestor Intermedio', 'wp-sence-sic'),
            [$this, 'text_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_credentials',
            ['field' => 'base_url', 'placeholder' => 'https://api.example.com']
        );

        add_settings_field(
            'id_sistema',
            __('ID Sistema', 'wp-sence-sic'),
            [$this, 'text_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_credentials',
            ['field' => 'id_sistema', 'disabled' => true, 'description' => 'Valor fijo: 1350']
        );

        // Sección de configuración
        add_settings_section(
            'wp_sence_sic_config',
            __('Configuración de Envíos', 'wp-sence-sic'),
            [$this, 'config_section_callback'],
            'wp-sence-sic-settings'
        );

        add_settings_field(
            'cron_time',
            __('Hora de Envío Diario', 'wp-sence-sic'),
            [$this, 'time_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_config',
            ['field' => 'cron_time']
        );

        add_settings_field(
            'timezone',
            __('Zona Horaria', 'wp-sence-sic'),
            [$this, 'timezone_field_callback'],
            'wp-sence-sic-settings',
            'wp_sence_sic_config',
            ['field' => 'timezone']
        );
    }

    public function sanitize_settings($input) {
        $sanitized = [];

        $sanitized['rut_otec'] = sanitize_text_field($input['rut_otec'] ?? '');

        // Token UUID en mayúsculas
        $sanitized['token_uuid'] = strtoupper(sanitize_text_field($input['token_uuid'] ?? ''));

        $sanitized['base_url'] = esc_url_raw($input['base_url'] ?? '');

        // ID Sistema siempre 1350
        $sanitized['id_sistema'] = '1350';

        $sanitized['cron_time'] = sanitize_text_field($input['cron_time'] ?? '22:15');
        $sanitized['timezone'] = sanitize_text_field($input['timezone'] ?? 'America/Santiago');

        // Si cambió la hora del cron, reprogramar
        $old_settings = get_option($this->option_name);
        if ($old_settings && $old_settings['cron_time'] !== $sanitized['cron_time']) {
            WP_SENCE_SIC_Cron::unschedule_events();
            WP_SENCE_SIC_Cron::schedule_events($sanitized['cron_time'], $sanitized['timezone']);
        }

        return $sanitized;
    }

    public function credentials_section_callback() {
        echo '<p>' . __('Configure las credenciales para conectarse al Gestor Intermedio de SENCE.', 'wp-sence-sic') . '</p>';
    }

    public function config_section_callback() {
        echo '<p>' . __('Configure el horario de envío automático de datos.', 'wp-sence-sic') . '</p>';
    }

    public function text_field_callback($args) {
        $settings = get_option($this->option_name);
        $value = $settings[$args['field']] ?? '';
        $placeholder = $args['placeholder'] ?? '';
        $disabled = isset($args['disabled']) && $args['disabled'] ? 'disabled' : '';
        $class = $args['class'] ?? 'regular-text';
        $description = $args['description'] ?? '';

        printf(
            '<input type="text" name="%s[%s]" value="%s" placeholder="%s" class="%s" %s />',
            $this->option_name,
            esc_attr($args['field']),
            esc_attr($value),
            esc_attr($placeholder),
            esc_attr($class),
            $disabled
        );

        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    public function time_field_callback($args) {
        $settings = get_option($this->option_name);
        $value = $settings[$args['field']] ?? '22:15';

        printf(
            '<input type="time" name="%s[%s]" value="%s" />',
            $this->option_name,
            esc_attr($args['field']),
            esc_attr($value)
        );
        echo '<p class="description">' . __('Hora en formato 24h (HH:MM)', 'wp-sence-sic') . '</p>';
    }

    public function timezone_field_callback($args) {
        $settings = get_option($this->option_name);
        $value = $settings[$args['field']] ?? 'America/Santiago';

        $timezones = [
            'America/Santiago' => 'América/Santiago (Chile)',
            'America/Argentina/Buenos_Aires' => 'América/Buenos Aires',
            'America/Bogota' => 'América/Bogotá',
            'America/Lima' => 'América/Lima',
            'America/Mexico_City' => 'América/Ciudad de México',
            'UTC' => 'UTC'
        ];

        printf('<select name="%s[%s]">', $this->option_name, esc_attr($args['field']));
        foreach ($timezones as $tz => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($tz),
                selected($value, $tz, false),
                esc_html($label)
            );
        }
        echo '</select>';
    }

    /**
     * Get a specific setting value
     */
    public static function get($key, $default = '') {
        $settings = get_option('wp_sence_sic_settings', []);
        return $settings[$key] ?? $default;
    }

    /**
     * Get all settings
     */
    public static function get_all() {
        return get_option('wp_sence_sic_settings', [
            'rut_otec' => '',
            'token_uuid' => '',
            'base_url' => '',
            'id_sistema' => '1350',
            'cron_time' => '22:15',
            'timezone' => 'America/Santiago'
        ]);
    }

    /**
     * Check if credentials are configured
     */
    public static function has_credentials() {
        $settings = self::get_all();
        return !empty($settings['rut_otec']) &&
               !empty($settings['token_uuid']) &&
               !empty($settings['base_url']);
    }
}
