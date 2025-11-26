# WP SENCE SIC Connector

Plugin de WordPress para integración con el Gestor Intermedio de SENCE (SIC) para Tutor LMS.

## Características

### 🔌 Configuración
- Configuración de credenciales SENCE (RUT OTEC, Token UUID, Base URL)
- ID Sistema fijo: 1350
- Token UUID automáticamente convertido a mayúsculas
- Configuración de zona horaria (default: America/Santiago)

### 📊 Tracking de Conectividad
- Script JavaScript (`tracker.js`) que envía pings cada 30 segundos
- Endpoint REST API `/wp-json/sence/v1/ping` para registrar conectividad
- Almacenamiento en tabla `wp_sence_connectivity` con:
  - `user_id`, `course_id`, `date_ymd`
  - `seconds_total`, `seconds_async`, `seconds_sync`
  - `last_ping_at`
- Detección automática de visibilidad de pestaña
- Envío final con `sendBeacon` al cerrar la página

### 🏷️ Mapeo de Códigos SIC
Metaboxes en el admin de WordPress para:
- **Cursos**: `codigoOferta`, `codigoGrupo`
- **Topics/Módulos**: `codigoModulo`
- **Lecciones**: `codigoActividad`

### 📦 Construcción de Payloads
Estructura JSON jerárquica:
```json
{
  "idSistema": 1350,
  "codigoOferta": "OF-2024-001",
  "codigoGrupo": "GRP-001",
  "alumnos": [
    {
      "rut": "12345678-9",
      "tiempoConectividad": 3600,
      "porcentajeAvance": 75.50,
      "estado": 1,
      "fechaInscripcion": "2024-01-15",
      "fechaInicio": "2024-01-15",
      "modulos": [
        {
          "codigoModulo": "MOD-001",
          "actividades": [
            {
              "codigoActividad": "ACT-001",
              "estado": 2,
              "nota": 6.5,
              "fechaTermino": "2024-02-01"
            }
          ]
        }
      ]
    }
  ]
}
```

**Estados:**
- `1`: En proceso
- `2`: Aprobado
- `3`: Reprobado

**Protección de Porcentaje:**
- El plugin previene que el `porcentajeAvance` disminuya respecto al último envío
- Se almacena en tabla `wp_sence_progress_tracking`

### 🔄 Cola de Envíos
Tabla `wp_sence_queue` con:
- Estados: `pending`, `sent`, `failed`
- Sistema de reintentos con backoff exponencial:
  - Intento 1: 5 minutos
  - Intento 2: 15 minutos (5 × 3)
  - Intento 3: 45 minutos (15 × 3)
- Máximo 3 reintentos por defecto
- Almacenamiento de `http_code`, `response_body`, `error_message`

### ⏰ WP-Cron Automático
- Envío diario programado (default: 22:15 hora de Chile)
- Procesamiento de reintentos cada hora
- Configurable desde el panel de administración

### 🎛️ Panel de Administración
Menú **SENCE SIC** con 4 secciones:

#### Dashboard
- Estado de conexión con botón "Probar Conexión"
- Estadísticas de cola (pendientes, enviados, fallidos, total)
- Próximo envío programado
- Botones de acción rápida:
  - Ejecutar envío ahora
  - Reintentar fallidos
  - Limpiar logs antiguos

#### Configuración
- RUT OTEC
- Token UUID (se convierte a mayúsculas automáticamente)
- URL Gestor Intermedio
- ID Sistema (fijo: 1350)
- Hora de envío diario (formato 24h)
- Zona horaria

#### Cola de Envíos
- Vista de todos los items en cola
- Filtros por estado (todos, pendientes, enviados, fallidos)
- Información detallada:
  - ID, Curso, Estado, Intentos
  - Código HTTP, Fecha de creación
  - Próximo intento programado
  - Mensaje de error (si aplica)

#### Logs
- Sistema de logging con niveles:
  - `debug`: Solo en modo WP_DEBUG
  - `info`: Información general
  - `warning`: Advertencias
  - `error`: Errores críticos
- Filtros por nivel
- Contexto expandible
- Auto-limpieza de logs antiguos (30+ días)
- **Seguridad**: No loguea tokens completos (solo primeros y últimos 4 caracteres)

### 🔐 Cliente API
- Implementado con `wp_remote_get` y `wp_remote_post`
- Timeout configurable (default: 30 segundos)
- Headers personalizados:
  - `Authorization: Bearer {token}`
  - `X-RUT-OTEC: {rut}`
- Endpoints:
  - `GET /historialEnvios`: Prueba de conexión y obtención de historial
  - `POST /enviarDatos`: Envío de datos de cursos
- Manejo robusto de errores
- Logging de requests/responses (sin exponer tokens)

### 📋 Tablas de Base de Datos

#### `wp_sence_connectivity`
Almacena tiempo de conectividad por usuario/curso/día.

#### `wp_sence_queue`
Cola de envíos con estados y reintentos.

#### `wp_sence_logs`
Logs del sistema con niveles y contexto.

#### `wp_sence_progress_tracking`
Tracking de porcentajes enviados para evitar decrementos.

## Instalación

1. Subir la carpeta `wp-sence-sic-connector` a `/wp-content/plugins/`
2. Activar el plugin desde el menú Plugins de WordPress
3. Ir a **SENCE SIC → Configuración** y configurar credenciales
4. Configurar códigos SIC en cursos, topics y lecciones
5. El plugin comenzará a trackear conectividad automáticamente

## Requisitos

- WordPress 5.8+
- PHP 7.4+
- Tutor LMS activo e instalado
- Credenciales del Gestor Intermedio SENCE

## Configuración de RUT en Usuarios

El plugin busca el RUT del alumno en los siguientes meta keys:
1. `sence_rut` (preferido)
2. `rut` (alternativo)

Asegúrate de que tus usuarios tengan el RUT almacenado en uno de estos campos.

## Notas de Seguridad

- Los tokens nunca se loguean completos (se enmascaran)
- Verificación de nonces en todas las acciones admin
- Permisos `manage_options` para panel de administración
- Sanitización de todos los inputs
- Verificación de capacidades en endpoints REST

## Desarrollo

### Estructura de Archivos
```
wp-sence-sic-connector/
├── wp-sence-sic-connector.php  # Plugin principal
├── includes/
│   ├── class-database.php       # Gestión de BD
│   ├── class-settings.php       # Configuración
│   ├── class-tracker.php        # Tracking de conectividad
│   ├── class-metaboxes.php      # Metaboxes SIC
│   ├── class-payload-builder.php # Construcción de JSON
│   ├── class-api-client.php     # Cliente API SENCE
│   ├── class-queue.php          # Sistema de cola
│   ├── class-cron.php           # WP-Cron
│   ├── class-admin.php          # Panel admin
│   └── class-logger.php         # Sistema de logs
├── assets/
│   ├── js/
│   │   └── tracker.js           # JavaScript tracking
│   └── css/
│       └── admin.css            # Estilos admin
└── README.md
```

### Hooks Disponibles

#### Actions
- `wp_sence_sic_daily_send`: Envío diario programado
- `wp_sence_sic_process_retries`: Procesamiento de reintentos

#### Funciones Útiles
```php
// Obtener configuración
$settings = WP_SENCE_SIC_Settings::get_all();

// Obtener conectividad
$db = WP_SENCE_SIC_Database::get_instance();
$seconds = $db->get_total_connectivity($user_id, $course_id);

// Construir payload
$builder = WP_SENCE_SIC_Payload_Builder::get_instance();
$payload = $builder->build_course_payload($course_id);

// Enviar a SENCE
$api = WP_SENCE_SIC_API_Client::get_instance();
$result = $api->send_course_data($payload);

// Loguear
WP_SENCE_SIC_Logger::info('Mensaje', ['context' => 'data']);
```

## Soporte

Para reportar bugs o solicitar funcionalidades, contactar al equipo de desarrollo.

## Licencia

GPL v2 or later

## Créditos

Desarrollado por **WebUnica** para integración con SENCE Chile.
