<?php
/**
 * Payload builder class
 * Constructs JSON payloads for SENCE SIC API
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_SENCE_SIC_Payload_Builder {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Build payload for a course
     */
    public function build_course_payload($course_id) {
        $course = get_post($course_id);
        if (!$course || $course->post_type !== 'courses') {
            return new WP_Error('invalid_course', 'Curso no válido');
        }

        // Obtener códigos SIC del curso
        $course_codes = WP_SENCE_SIC_Metaboxes::get_course_codes($course_id);

        if (empty($course_codes['codigoOferta']) || empty($course_codes['codigoGrupo'])) {
            return new WP_Error('missing_codes', 'Faltan códigos SIC en el curso');
        }

        // Obtener alumnos inscritos
        $students = tutor_utils()->get_students_by_course($course_id);

        if (empty($students)) {
            return new WP_Error('no_students', 'No hay alumnos inscritos en el curso');
        }

        $alumnos_data = [];

        foreach ($students as $student) {
            $student_data = $this->build_student_data($student->ID, $course_id);
            if (!is_wp_error($student_data) && !empty($student_data)) {
                $alumnos_data[] = $student_data;
            }
        }

        if (empty($alumnos_data)) {
            return new WP_Error('no_student_data', 'No hay datos de alumnos para enviar');
        }

        // Construir payload final
        $payload = [
            'idSistema' => (int) WP_SENCE_SIC_Settings::get('id_sistema', '1350'),
            'codigoOferta' => $course_codes['codigoOferta'],
            'codigoGrupo' => $course_codes['codigoGrupo'],
            'alumnos' => $alumnos_data
        ];

        return $payload;
    }

    /**
     * Build student data including modules and activities
     */
    private function build_student_data($user_id, $course_id) {
        $user = get_userdata($user_id);
        if (!$user) {
            return new WP_Error('invalid_user', 'Usuario no válido');
        }

        // Obtener RUT del usuario (asumiendo que está en user meta)
        $rut = get_user_meta($user_id, 'sence_rut', true);
        if (empty($rut)) {
            // Si no hay RUT específico de SENCE, intentar con otros campos
            $rut = get_user_meta($user_id, 'rut', true);
        }

        if (empty($rut)) {
            WP_SENCE_SIC_Logger::warning('Usuario sin RUT', [
                'user_id' => $user_id,
                'course_id' => $course_id
            ]);
            return null;
        }

        // Obtener conectividad total
        $db = WP_SENCE_SIC_Database::get_instance();
        $connectivity = $db->get_total_connectivity($user_id, $course_id);

        // Obtener progreso del curso
        $progress = tutor_utils()->get_course_completed_percent($course_id, $user_id);
        $progress = round($progress, 2);

        // Verificar que el porcentaje no disminuya
        $last_sent_percentage = $db->get_last_sent_percentage($user_id, $course_id);
        if ($progress < $last_sent_percentage) {
            WP_SENCE_SIC_Logger::info('Porcentaje no enviado (menor que el último)', [
                'user_id' => $user_id,
                'course_id' => $course_id,
                'current' => $progress,
                'last_sent' => $last_sent_percentage
            ]);
            // Usar el último porcentaje enviado
            $progress = $last_sent_percentage;
        }

        // Determinar estado: 1=En proceso, 2=Aprobado, 3=Reprobado
        $estado = 1; // Por defecto en proceso
        if ($progress >= 100) {
            $is_completed = tutor_utils()->is_completed_course($course_id, $user_id);
            if ($is_completed) {
                // Verificar si tiene nota de aprobación
                $grade = $this->get_student_grade($user_id, $course_id);
                $estado = ($grade && $grade >= 4.0) ? 2 : 3; // 4.0 es nota de aprobación típica
            }
        }

        // Obtener fechas
        $enrollment = tutor_utils()->get_enroll_info($course_id, $user_id);
        $fecha_inscripcion = $enrollment ? date('Y-m-d', strtotime($enrollment->post_date)) : date('Y-m-d');

        $fecha_inicio = $fecha_inscripcion; // Podría ser diferente si tienes un campo específico
        $fecha_termino = null;

        if ($estado > 1) {
            $completed_date = tutor_utils()->get_course_complete_time($course_id, $user_id);
            $fecha_termino = $completed_date ? date('Y-m-d', $completed_date) : null;
        }

        // Construir módulos
        $modulos = $this->build_modules_data($user_id, $course_id);

        $student_data = [
            'rut' => $rut,
            'tiempoConectividad' => (int) $connectivity,
            'porcentajeAvance' => $progress,
            'estado' => $estado,
            'fechaInscripcion' => $fecha_inscripcion,
            'fechaInicio' => $fecha_inicio
        ];

        if ($fecha_termino) {
            $student_data['fechaTermino'] = $fecha_termino;
        }

        if (!empty($modulos)) {
            $student_data['modulos'] = $modulos;
        }

        return $student_data;
    }

    /**
     * Build modules data
     */
    private function build_modules_data($user_id, $course_id) {
        $topics = tutor_utils()->get_topics($course_id);
        if (!$topics || !$topics->have_posts()) {
            return [];
        }

        $modulos = [];

        while ($topics->have_posts()) {
            $topics->the_post();
            $topic_id = get_the_ID();

            $codigo_modulo = WP_SENCE_SIC_Metaboxes::get_topic_code($topic_id);
            if (empty($codigo_modulo)) {
                continue; // Saltar módulos sin código
            }

            // Construir actividades del módulo
            $actividades = $this->build_activities_data($user_id, $course_id, $topic_id);

            $modulo = [
                'codigoModulo' => $codigo_modulo
            ];

            if (!empty($actividades)) {
                $modulo['actividades'] = $actividades;
            }

            $modulos[] = $modulo;
        }

        wp_reset_postdata();

        return $modulos;
    }

    /**
     * Build activities data
     */
    private function build_activities_data($user_id, $course_id, $topic_id) {
        $lessons = tutor_utils()->get_course_contents_by_topic($topic_id, -1);
        if (!$lessons) {
            return [];
        }

        $actividades = [];

        foreach ($lessons as $lesson) {
            if ($lesson->post_type !== 'lesson') {
                continue;
            }

            $codigo_actividad = WP_SENCE_SIC_Metaboxes::get_lesson_code($lesson->ID);
            if (empty($codigo_actividad)) {
                continue; // Saltar actividades sin código
            }

            // Verificar si la lección está completada
            $is_completed = tutor_utils()->is_completed_lesson($lesson->ID, $user_id);

            // Obtener nota si existe
            $nota = $this->get_lesson_grade($user_id, $lesson->ID);

            $actividad = [
                'codigoActividad' => $codigo_actividad,
                'estado' => $is_completed ? 2 : 1, // 1=En proceso, 2=Completado
            ];

            if ($nota !== null) {
                $actividad['nota'] = $nota;
            }

            if ($is_completed) {
                // Intentar obtener fecha de completación
                $completion_date = $this->get_lesson_completion_date($user_id, $lesson->ID);
                if ($completion_date) {
                    $actividad['fechaTermino'] = $completion_date;
                }
            }

            $actividades[] = $actividad;
        }

        return $actividades;
    }

    /**
     * Get student's final grade for course
     */
    private function get_student_grade($user_id, $course_id) {
        // Tutor LMS guarda las notas finales
        $grade_info = tutor_utils()->get_course_grade_html($course_id, $user_id);

        // Si hay un sistema de calificaciones personalizado, adaptarlo aquí
        // Por ahora retornamos null si no hay nota
        return null;
    }

    /**
     * Get lesson grade
     */
    private function get_lesson_grade($user_id, $lesson_id) {
        // Verificar si hay quizzes asociados a la lección
        // Tutor LMS maneja las notas de quizzes
        global $wpdb;

        $quiz_attempt = $wpdb->get_row($wpdb->prepare(
            "SELECT earned_marks, total_marks
            FROM {$wpdb->prefix}tutor_quiz_attempts
            WHERE user_id = %d
            AND quiz_id IN (
                SELECT ID FROM {$wpdb->posts}
                WHERE post_parent = %d AND post_type = 'tutor_quiz'
            )
            ORDER BY attempt_id DESC
            LIMIT 1",
            $user_id,
            $lesson_id
        ));

        if ($quiz_attempt && $quiz_attempt->total_marks > 0) {
            $percentage = ($quiz_attempt->earned_marks / $quiz_attempt->total_marks) * 100;
            // Convertir a escala 1-7 (sistema chileno)
            $nota = 1 + ($percentage / 100) * 6;
            return round($nota, 1);
        }

        return null;
    }

    /**
     * Get lesson completion date
     */
    private function get_lesson_completion_date($user_id, $lesson_id) {
        global $wpdb;

        $completion = $wpdb->get_var($wpdb->prepare(
            "SELECT comment_date
            FROM {$wpdb->comments}
            WHERE comment_type = 'tutor_lesson_complete'
            AND user_id = %d
            AND comment_post_ID = %d
            ORDER BY comment_ID DESC
            LIMIT 1",
            $user_id,
            $lesson_id
        ));

        return $completion ? date('Y-m-d', strtotime($completion)) : null;
    }
}
