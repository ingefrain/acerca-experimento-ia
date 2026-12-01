# Prototipo local de Checador Acerca
Abrir index.html directamente en Edge/Chrome/Firefox. Sin instalación, servidor, PHP ni base. Los assets se reutilizan desde public; conservar esta ubicación dentro del repositorio. La galería usa el inventario existente, sin volver a auditar sus hashes.

Todo es simulación en memoria; no introducir datos reales. Reiniciar pide confirmación; recargar también restablece todo. CSP connect-src none y form-action none impiden llamadas de datos y formularios externos. Sin credenciales, cookies, localStorage, GPS, pagos, notificaciones ni service workers.

Recorridos: Trabajador → Inicio → Empresas → Expediente → Navegador → Checar (entrada/descanso/regreso/salida) → Comprobante/Historial → Aclaración → Reporte. Residente → Obras → Terminal/QR → Asistida → Preparación offline → Captura local → Sincronización → Conciliación. Administrador tiene listas filtrables y borradores representativos para los quince apartados, no motores de negocio.

Componentes estáticos: card, field, select, form, table, advanced, confirmAction, receipt/events y galería. El diseño usa admin.css real (#7A3CFF, tipografía system-ui); prototype.css sólo compone el prototipo. Los componentes Blade state/notice/advanced están en resources/views/components/labor, sin nuevas rutas.

Límites: QR decorativo no escaneable; no TTL/cripto reales, clasificación de horas, firma, exportación legal, política comercial, sincronización durable ni aprovisionamiento. D-057 no adoptada. Historial de confirmaciones/versiones es una demostración de UI, no evidencia probatoria. Los apartados administrativos son prototipos representativos, no reproducción de cada variante SVG.

Trazabilidad: lotes 01–08, UI-CH/DES/OFF (checado); TER/CEN (residente); ADM/ORG/HOR/JOR/ACL/REP/CON/PRI/AUD (administrador). Galería enlaza los 142 SVG originales. UI-EMP no tiene mockup específico: se conserva referencia local A/B/5.02.
