<?php
/**
 * Metaboxes for SIC code mapping
 * Adds metaboxes to courses, topics, and lessons for SENCE SIC codes
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Metaboxes {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('add_meta_boxes', [$this, 'add_metaboxes']);
        add_action('save_post', [$this, 'save_metabox_data']);
    }

    /**
     * Add metaboxes to Tutor LMS post types
     */
    public function add_metaboxes() {
        // Metabox para cursos (codigoOferta, codigoGrupo)
        add_meta_box(
            'wp_sence_sic_course_codes',
            __('Códigos SIC SENCE', 'wp-sence-sic'),
            [$this, 'render_course_metabox'],
            'courses',
            'side',
            'high'
        );

        // Metabox para topics (codigoModulo)
        add_meta_box(
            'wp_sence_sic_topic_codes',
            __('Códigos SIC SENCE', 'wp-sence-sic'),
            [$this, 'render_topic_metabox'],
            'topics',
            'side',
            'high'
        );

        // Metabox para lecciones (codigoActividad)
        add_meta_box(
            'wp_sence_sic_lesson_codes',
            __('Códigos SIC SENCE', 'wp-sence-sic'),
            [$this, 'render_lesson_metabox'],
            'lesson',
            'side',
            'high'
        );
    }

    /**
     * Render metabox for courses
     */
    public function render_course_metabox($post) {
        wp_nonce_field('wp_sence_sic_course_nonce', 'wp_sence_sic_course_nonce');

        $codigo_oferta = get_post_meta($post->ID, '_sence_codigo_oferta', true);
        $codigo_grupo = get_post_meta($post->ID, '_sence_codigo_grupo', true);

        ?>
        <p>
            <label for="sence_codigo_oferta"><strong><?php _e('Código Oferta:', 'wp-sence-sic'); ?></strong></label><br>
            <input type="text"
                   id="sence_codigo_oferta"
                   name="sence_codigo_oferta"
                   value="<?php echo esc_attr($codigo_oferta); ?>"
                   class="widefat"
                   placeholder="Ej: OF-2024-001">
            <span class="description"><?php _e('Código de oferta SENCE', 'wp-sence-sic'); ?></span>
        </p>
        <p>
            <label for="sence_codigo_grupo"><strong><?php _e('Código Grupo:', 'wp-sence-sic'); ?></strong></label><br>
            <input type="text"
                   id="sence_codigo_grupo"
                   name="sence_codigo_grupo"
                   value="<?php echo esc_attr($codigo_grupo); ?>"
                   class="widefat"
                   placeholder="Ej: GRP-001">
            <span class="description"><?php _e('Código de grupo SENCE', 'wp-sence-sic'); ?></span>
        </p>
        <?php
    }

    /**
     * Render metabox for topics
     */
    public function render_topic_metabox($post) {
        wp_nonce_field('wp_sence_sic_topic_nonce', 'wp_sence_sic_topic_nonce');

        $codigo_modulo = get_post_meta($post->ID, '_sence_codigo_modulo', true);

        ?>
        <p>
            <label for="sence_codigo_modulo"><strong><?php _e('Código Módulo:', 'wp-sence-sic'); ?></strong></label><br>
            <input type="text"
                   id="sence_codigo_modulo"
                   name="sence_codigo_modulo"
                   value="<?php echo esc_attr($codigo_modulo); ?>"
                   class="widefat"
                   placeholder="Ej: MOD-001">
            <span class="description"><?php _e('Código de módulo SENCE', 'wp-sence-sic'); ?></span>
        </p>
        <?php
    }

    /**
     * Render metabox for lessons
     */
    public function render_lesson_metabox($post) {
        wp_nonce_field('wp_sence_sic_lesson_nonce', 'wp_sence_sic_lesson_nonce');

        $codigo_actividad = get_post_meta($post->ID, '_sence_codigo_actividad', true);

        ?>
        <p>
            <label for="sence_codigo_actividad"><strong><?php _e('Código Actividad:', 'wp-sence-sic'); ?></strong></label><br>
            <input type="text"
                   id="sence_codigo_actividad"
                   name="sence_codigo_actividad"
                   value="<?php echo esc_attr($codigo_actividad); ?>"
                   class="widefat"
                   placeholder="Ej: ACT-001">
            <span class="description"><?php _e('Código de actividad SENCE', 'wp-sence-sic'); ?></span>
        </p>
        <?php
    }

    /**
     * Save metabox data
     */
    public function save_metabox_data($post_id) {
        // Verificar autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Verificar permisos
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $post_type = get_post_type($post_id);

        // Guardar datos de curso
        if ($post_type === 'courses') {
            if (!isset($_POST['wp_sence_sic_course_nonce']) ||
                !wp_verify_nonce($_POST['wp_sence_sic_course_nonce'], 'wp_sence_sic_course_nonce')) {
                return;
            }

            if (isset($_POST['sence_codigo_oferta'])) {
                update_post_meta($post_id, '_sence_codigo_oferta', sanitize_text_field($_POST['sence_codigo_oferta']));
            }

            if (isset($_POST['sence_codigo_grupo'])) {
                update_post_meta($post_id, '_sence_codigo_grupo', sanitize_text_field($_POST['sence_codigo_grupo']));
            }
        }

        // Guardar datos de topic
        if ($post_type === 'topics') {
            if (!isset($_POST['wp_sence_sic_topic_nonce']) ||
                !wp_verify_nonce($_POST['wp_sence_sic_topic_nonce'], 'wp_sence_sic_topic_nonce')) {
                return;
            }

            if (isset($_POST['sence_codigo_modulo'])) {
                update_post_meta($post_id, '_sence_codigo_modulo', sanitize_text_field($_POST['sence_codigo_modulo']));
            }
        }

        // Guardar datos de lesson
        if ($post_type === 'lesson') {
            if (!isset($_POST['wp_sence_sic_lesson_nonce']) ||
                !wp_verify_nonce($_POST['wp_sence_sic_lesson_nonce'], 'wp_sence_sic_lesson_nonce')) {
                return;
            }

            if (isset($_POST['sence_codigo_actividad'])) {
                update_post_meta($post_id, '_sence_codigo_actividad', sanitize_text_field($_POST['sence_codigo_actividad']));
            }
        }
    }

    /**
     * Get course SIC codes
     */
    public static function get_course_codes($course_id) {
        return [
            'codigoOferta' => get_post_meta($course_id, '_sence_codigo_oferta', true),
            'codigoGrupo' => get_post_meta($course_id, '_sence_codigo_grupo', true)
        ];
    }

    /**
     * Get topic/module SIC code
     */
    public static function get_topic_code($topic_id) {
        return get_post_meta($topic_id, '_sence_codigo_modulo', true);
    }

    /**
     * Get lesson/activity SIC code
     */
    public static function get_lesson_code($lesson_id) {
        return get_post_meta($lesson_id, '_sence_codigo_actividad', true);
    }
}
