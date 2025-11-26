<?php
/**
 * Admin panel class
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Admin {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_init', [$this, 'handle_admin_actions']);
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('SENCE SIC', 'wp-sence-sic'),
            __('SENCE SIC', 'wp-sence-sic'),
            'manage_options',
            'wp-sence-sic',
            [$this, 'render_dashboard'],
            'dashicons-cloud-upload',
            30
        );

        add_submenu_page(
            'wp-sence-sic',
            __('Dashboard', 'wp-sence-sic'),
            __('Dashboard', 'wp-sence-sic'),
            'manage_options',
            'wp-sence-sic',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'wp-sence-sic',
            __('Configuración', 'wp-sence-sic'),
            __('Configuración', 'wp-sence-sic'),
            'manage_options',
            'wp-sence-sic-settings',
            [$this, 'render_settings']
        );

        add_submenu_page(
            'wp-sence-sic',
            __('Cola de Envíos', 'wp-sence-sic'),
            __('Cola de Envíos', 'wp-sence-sic'),
            'manage_options',
            'wp-sence-sic-queue',
            [$this, 'render_queue']
        );

        add_submenu_page(
            'wp-sence-sic',
            __('Logs', 'wp-sence-sic'),
            __('Logs', 'wp-sence-sic'),
            'manage_options',
            'wp-sence-sic-logs',
            [$this, 'render_logs']
        );
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'wp-sence-sic') === false) {
            return;
        }

        wp_enqueue_style(
            'wp-sence-sic-admin',
            WP_SENCE_SIC_PLUGIN_URL . 'assets/css/admin.css',
            [],
            WP_SENCE_SIC_VERSION
        );
    }

    /**
     * Handle admin actions
     */
    public function handle_admin_actions() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Test connection
        if (isset($_POST['sence_test_connection']) && check_admin_referer('sence_test_connection')) {
            $api = WP_SENCE_SIC_API_Client::get_instance();
            $result = $api->test_connection();

            if ($result['success']) {
                add_settings_error('wp_sence_sic', 'test_success',
                    __('Conexión exitosa con SENCE', 'wp-sence-sic'), 'success');
            } else {
                add_settings_error('wp_sence_sic', 'test_error',
                    sprintf(__('Error de conexión: %s', 'wp-sence-sic'), $result['message']), 'error');
            }
        }

        // Trigger manual send
        if (isset($_POST['sence_trigger_send']) && check_admin_referer('sence_trigger_send')) {
            WP_SENCE_SIC_Cron::trigger_now();
            add_settings_error('wp_sence_sic', 'send_triggered',
                __('Envío manual iniciado. Revise los logs para más detalles.', 'wp-sence-sic'), 'success');
        }

        // Retry failed
        if (isset($_POST['sence_retry_failed']) && check_admin_referer('sence_retry_failed')) {
            $queue = WP_SENCE_SIC_Queue::get_instance();
            $count = $queue->retry_failed();
            add_settings_error('wp_sence_sic', 'retry_triggered',
                sprintf(__('Se reintentaron %d envíos fallidos.', 'wp-sence-sic'), $count), 'success');
        }

        // Clear logs
        if (isset($_POST['sence_clear_logs']) && check_admin_referer('sence_clear_logs')) {
            WP_SENCE_SIC_Logger::clear_old_logs(30);
            add_settings_error('wp_sence_sic', 'logs_cleared',
                __('Logs antiguos eliminados.', 'wp-sence-sic'), 'success');
        }
    }

    /**
     * Render dashboard page
     */
    public function render_dashboard() {
        $settings = WP_SENCE_SIC_Settings::get_all();
        $queue_stats = WP_SENCE_SIC_Queue::get_instance()->get_stats();
        $next_scheduled = WP_SENCE_SIC_Cron::get_next_scheduled();

        ?>
        <div class="wrap">
            <h1><?php _e('SENCE SIC - Dashboard', 'wp-sence-sic'); ?></h1>

            <?php settings_errors('wp_sence_sic'); ?>

            <div class="sence-dashboard">
                <!-- Connection Status -->
                <div class="sence-card">
                    <h2><?php _e('Estado de Conexión', 'wp-sence-sic'); ?></h2>

                    <?php if (WP_SENCE_SIC_Settings::has_credentials()): ?>
                        <p class="sence-status sence-status-success">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <?php _e('Credenciales configuradas', 'wp-sence-sic'); ?>
                        </p>

                        <form method="post" style="margin-top: 15px;">
                            <?php wp_nonce_field('sence_test_connection'); ?>
                            <button type="submit" name="sence_test_connection" class="button button-secondary">
                                <?php _e('Probar Conexión', 'wp-sence-sic'); ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <p class="sence-status sence-status-error">
                            <span class="dashicons dashicons-warning"></span>
                            <?php _e('Credenciales no configuradas', 'wp-sence-sic'); ?>
                        </p>
                        <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-settings'); ?>" class="button button-primary">
                            <?php _e('Configurar Ahora', 'wp-sence-sic'); ?>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Queue Stats -->
                <div class="sence-card">
                    <h2><?php _e('Estadísticas de Envíos', 'wp-sence-sic'); ?></h2>

                    <div class="sence-stats">
                        <div class="sence-stat">
                            <div class="sence-stat-value"><?php echo esc_html($queue_stats['pending']); ?></div>
                            <div class="sence-stat-label"><?php _e('Pendientes', 'wp-sence-sic'); ?></div>
                        </div>
                        <div class="sence-stat">
                            <div class="sence-stat-value sence-stat-success"><?php echo esc_html($queue_stats['sent']); ?></div>
                            <div class="sence-stat-label"><?php _e('Enviados', 'wp-sence-sic'); ?></div>
                        </div>
                        <div class="sence-stat">
                            <div class="sence-stat-value sence-stat-error"><?php echo esc_html($queue_stats['failed']); ?></div>
                            <div class="sence-stat-label"><?php _e('Fallidos', 'wp-sence-sic'); ?></div>
                        </div>
                        <div class="sence-stat">
                            <div class="sence-stat-value"><?php echo esc_html($queue_stats['total']); ?></div>
                            <div class="sence-stat-label"><?php _e('Total', 'wp-sence-sic'); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Scheduled Tasks -->
                <div class="sence-card">
                    <h2><?php _e('Tareas Programadas', 'wp-sence-sic'); ?></h2>

                    <?php if ($next_scheduled): ?>
                        <p>
                            <strong><?php _e('Próximo envío automático:', 'wp-sence-sic'); ?></strong><br>
                            <?php echo esc_html($next_scheduled['datetime']); ?><br>
                            <small><?php printf(__('En %s', 'wp-sence-sic'), $next_scheduled['human']); ?></small>
                        </p>
                    <?php else: ?>
                        <p class="sence-status sence-status-warning">
                            <?php _e('No hay envíos programados', 'wp-sence-sic'); ?>
                        </p>
                    <?php endif; ?>

                    <p><strong><?php _e('Hora configurada:', 'wp-sence-sic'); ?></strong> <?php echo esc_html($settings['cron_time']); ?> (<?php echo esc_html($settings['timezone']); ?>)</p>

                    <form method="post" style="margin-top: 15px;">
                        <?php wp_nonce_field('sence_trigger_send'); ?>
                        <button type="submit" name="sence_trigger_send" class="button button-primary">
                            <?php _e('Ejecutar Envío Ahora', 'wp-sence-sic'); ?>
                        </button>
                    </form>
                </div>

                <!-- Quick Actions -->
                <div class="sence-card">
                    <h2><?php _e('Acciones Rápidas', 'wp-sence-sic'); ?></h2>

                    <?php if ($queue_stats['failed'] > 0): ?>
                        <form method="post" style="margin-bottom: 10px;">
                            <?php wp_nonce_field('sence_retry_failed'); ?>
                            <button type="submit" name="sence_retry_failed" class="button button-secondary">
                                <?php _e('Reintentar Fallidos', 'wp-sence-sic'); ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <form method="post">
                        <?php wp_nonce_field('sence_clear_logs'); ?>
                        <button type="submit" name="sence_clear_logs" class="button button-secondary"
                                onclick="return confirm('<?php _e('¿Eliminar logs antiguos (más de 30 días)?', 'wp-sence-sic'); ?>')">
                            <?php _e('Limpiar Logs Antiguos', 'wp-sence-sic'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render settings page
     */
    public function render_settings() {
        ?>
        <div class="wrap">
            <h1><?php _e('Configuración SENCE SIC', 'wp-sence-sic'); ?></h1>

            <form method="post" action="options.php">
                <?php
                settings_fields('wp_sence_sic_settings_group');
                do_settings_sections('wp-sence-sic-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render queue page
     */
    public function render_queue() {
        $queue = WP_SENCE_SIC_Queue::get_instance();

        $filter_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : null;
        $items = $queue->get_items($filter_status, 50);

        ?>
        <div class="wrap">
            <h1><?php _e('Cola de Envíos', 'wp-sence-sic'); ?></h1>

            <div class="sence-filters">
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-queue'); ?>"
                   class="button <?php echo !$filter_status ? 'button-primary' : ''; ?>">
                    <?php _e('Todos', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-queue&status=pending'); ?>"
                   class="button <?php echo $filter_status === 'pending' ? 'button-primary' : ''; ?>">
                    <?php _e('Pendientes', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-queue&status=sent'); ?>"
                   class="button <?php echo $filter_status === 'sent' ? 'button-primary' : ''; ?>">
                    <?php _e('Enviados', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-queue&status=failed'); ?>"
                   class="button <?php echo $filter_status === 'failed' ? 'button-primary' : ''; ?>">
                    <?php _e('Fallidos', 'wp-sence-sic'); ?>
                </a>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('ID', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Curso', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Estado', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Intentos', 'wp-sence-sic'); ?></th>
                        <th><?php _e('HTTP', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Fecha', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Próximo Intento', 'wp-sence-sic'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="7"><?php _e('No hay items en la cola', 'wp-sence-sic'); ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo esc_html($item->id); ?></td>
                                <td>
                                    <?php
                                    $course = get_post($item->course_id);
                                    echo $course ? esc_html($course->post_title) : __('Curso no encontrado', 'wp-sence-sic');
                                    ?>
                                </td>
                                <td>
                                    <span class="sence-badge sence-badge-<?php echo esc_attr($item->status); ?>">
                                        <?php echo esc_html(ucfirst($item->status)); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html($item->retry_count . '/' . $item->max_retries); ?></td>
                                <td><?php echo $item->http_code ? esc_html($item->http_code) : '-'; ?></td>
                                <td><?php echo esc_html($item->created_at); ?></td>
                                <td><?php echo $item->next_retry_at ? esc_html($item->next_retry_at) : '-'; ?></td>
                            </tr>
                            <?php if ($item->error_message): ?>
                                <tr>
                                    <td colspan="7" class="sence-error-detail">
                                        <small><strong><?php _e('Error:', 'wp-sence-sic'); ?></strong> <?php echo esc_html($item->error_message); ?></small>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Render logs page
     */
    public function render_logs() {
        $filter_level = isset($_GET['level']) ? sanitize_text_field($_GET['level']) : null;
        $logs = WP_SENCE_SIC_Logger::get_logs($filter_level, 100);

        ?>
        <div class="wrap">
            <h1><?php _e('Logs del Sistema', 'wp-sence-sic'); ?></h1>

            <div class="sence-filters">
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-logs'); ?>"
                   class="button <?php echo !$filter_level ? 'button-primary' : ''; ?>">
                    <?php _e('Todos', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-logs&level=error'); ?>"
                   class="button <?php echo $filter_level === 'error' ? 'button-primary' : ''; ?>">
                    <?php _e('Errores', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-logs&level=warning'); ?>"
                   class="button <?php echo $filter_level === 'warning' ? 'button-primary' : ''; ?>">
                    <?php _e('Advertencias', 'wp-sence-sic'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=wp-sence-sic-logs&level=info'); ?>"
                   class="button <?php echo $filter_level === 'info' ? 'button-primary' : ''; ?>">
                    <?php _e('Info', 'wp-sence-sic'); ?>
                </a>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th width="150"><?php _e('Fecha', 'wp-sence-sic'); ?></th>
                        <th width="100"><?php _e('Nivel', 'wp-sence-sic'); ?></th>
                        <th><?php _e('Mensaje', 'wp-sence-sic'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="3"><?php _e('No hay logs disponibles', 'wp-sence-sic'); ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo esc_html($log->created_at); ?></td>
                                <td>
                                    <span class="sence-badge sence-badge-<?php echo esc_attr($log->level); ?>">
                                        <?php echo esc_html(ucfirst($log->level)); ?>
                                    </span>
                                </td>
                                <td>
                                    <strong><?php echo esc_html($log->message); ?></strong>
                                    <?php if ($log->context): ?>
                                        <details style="margin-top: 5px;">
                                            <summary style="cursor: pointer; color: #666;">
                                                <?php _e('Ver contexto', 'wp-sence-sic'); ?>
                                            </summary>
                                            <pre style="background: #f5f5f5; padding: 10px; margin-top: 5px; overflow-x: auto;"><?php echo esc_html(print_r(json_decode($log->context, true), true)); ?></pre>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
