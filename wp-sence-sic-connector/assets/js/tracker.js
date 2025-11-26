/**
 * SENCE Connectivity Tracker
 * Envía pings cada 30 segundos para registrar el tiempo de conectividad del alumno
 */

(function() {
    'use strict';

    // Verificar que estamos en una página de curso de Tutor LMS
    if (typeof senceTrackerData === 'undefined') {
        return;
    }

    const {
        ajaxUrl,
        nonce,
        userId,
        courseId,
        sessionType,
        pingInterval
    } = senceTrackerData;

    let pingTimer = null;
    let isActive = true;

    /**
     * Envía un ping al servidor
     */
    function sendPing() {
        if (!isActive || !userId || !courseId) {
            return;
        }

        fetch(ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                user_id: userId,
                course_id: courseId,
                session_type: sessionType,
                nonce: nonce
            }),
            keepalive: true
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.debug('[SENCE Tracker] Ping registrado:', data.data);
            } else {
                console.warn('[SENCE Tracker] Error en ping:', data.message);
            }
        })
        .catch(error => {
            console.error('[SENCE Tracker] Error de red:', error);
        });
    }

    /**
     * Inicia el tracking
     */
    function startTracking() {
        // Enviar ping inmediato
        sendPing();

        // Configurar intervalo
        pingTimer = setInterval(sendPing, pingInterval * 1000);

        console.log('[SENCE Tracker] Tracking iniciado. Intervalo:', pingInterval, 'segundos');
    }

    /**
     * Detiene el tracking
     */
    function stopTracking() {
        if (pingTimer) {
            clearInterval(pingTimer);
            pingTimer = null;
        }
        isActive = false;
        console.log('[SENCE Tracker] Tracking detenido');
    }

    /**
     * Detecta cuando el usuario se va de la página
     */
    function handleVisibilityChange() {
        if (document.hidden) {
            // Usuario cambió de pestaña o minimizó
            stopTracking();
        } else {
            // Usuario volvió a la pestaña
            isActive = true;
            startTracking();
        }
    }

    /**
     * Envía ping final antes de cerrar la página
     */
    function handleBeforeUnload() {
        // Enviar ping final sincrónico usando sendBeacon si está disponible
        if (navigator.sendBeacon && ajaxUrl) {
            const formData = new FormData();
            formData.append('user_id', userId);
            formData.append('course_id', courseId);
            formData.append('session_type', sessionType);
            formData.append('nonce', nonce);

            navigator.sendBeacon(ajaxUrl, formData);
        }
    }

    // Event listeners
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('beforeunload', handleBeforeUnload);

    // Iniciar tracking cuando se carga la página
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startTracking);
    } else {
        startTracking();
    }

    // Exponer funciones globalmente para debugging
    window.senceTracker = {
        start: startTracking,
        stop: stopTracking,
        ping: sendPing,
        isActive: () => isActive
    };

})();
