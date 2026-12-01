# CHECADOR ACERCA — Sistema visual y mockups móviles 01

**Fase 03 del Plan Maestro · Versión 0.1 · Fecha: 28-11-2026**  
**Estado:** propuesta de alta fidelidad, pendiente de revisión del propietario. No es una implementación, ni una autorización de programación, migración o publicación.  
**Destino:** `docs/asistencia/03_MOCKUPS_CHECADO_MOVIL.md` y `docs/asistencia/ux/mockups/checado_movil/`.

## 1. Objetivo y fuentes de diseño

Convertir los wireframes ya elaborados de checado personal, ubicación, descansos, respuestas contextuales y continuidad offline en composiciones de alta fidelidad que respeten la interfaz de Acerca. Se preservan los IDs y las versiones de referencia; los nuevos archivos tienen sufijo `mockup` y se mantienen separados de `ux/wireframes/`. Se utilizaron como fuentes `02_WIREFRAMES_CHECADO_TERMINAL.md`, `DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md`, `02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md` y las capturas aportadas de DA-01A/B. D-058 (mensajes y salida anticipada) continúa como propuesta de diseño, no como nueva decisión aprobada. No se altera D-015 ni se adopta D-057 en este paquete.

El sitio público comercial diseñado con Lovable y la aplicación operativa comparten marca, pero no necesitan el mismo tratamiento de animaciones o composición. El checador prioriza simplicidad y velocidad. No trasladar al panel operativo animaciones GSAP o scroll storytelling de la web comercial.

## 2. Sistema visual candidato

| Token | Valor de referencia | Finalidad |
|---|---|---|
| Principal | `#7C3AED` | Acción primaria, controles activos |
| Principal oscuro | `#5B21B6` | Texto de enlaces y énfasis sobre fondos claros |
| Principal suave | `#F0E9FF` | Acentos y superficies secundarias |
| Azul | `#2563EB` | Información; usar variante oscura para texto pequeño si es necesario |
| Azul noche | `#111827` | Navegación administrativa |
| Fondo | `#F4F5F9` | Superficie general |
| Tarjeta | `#FFFFFF` | Contenido |
| Texto | `#18243A` | Lectura principal |
| Texto secundario | `#526178` | Ayudas, etiquetas y metadatos |
| Borde | `#DCE1EA` | Separación de superficies |
| Confirmado | `#166534` / `#E9F7EE` | Persistencia confirmada |
| Advertencia | `#92400E` / `#FFF3DB` | Estado pendiente, incertidumbre, revisión o alerta |
| Error | `#B91C1C` / `#FDECEC` | Error o denegación explícita |

El archivo `ux/mockups/checado_movil/tokens_propuesta.json` contiene valores candidatos, no CSS destinado a producción. Codex debe comparar con tokens, tipografía, componentes y clases reales del repositorio antes de trasladarlos. No crear un segundo sistema de diseño ni usar el marcador de compilación como color de marca. La tipografía Lato utilizada en los SVG es una referencia de visualización, no una instrucción para añadir una dependencia tipográfica; adoptar la tipografía vigente de Acerca. No se incluyen archivos de fuentes. Las unidades de referencia son píxeles CSS: ancho 390, margen lateral 20, ritmo de 4/8, títulos 26, texto operativo 14–15, ayudas 12–13, botones 48–54 de alto, radio 12 y tarjetas 15. Escalas y espaciado deben ajustarse de manera fluida a 320/390 px y otros tamaños. El ancho 390 no constituye validación responsive ni WCAG.

**Marca empresarial:** una tarjeta única con nombre/logotipo o inicial de respaldo, centro y número del empleado cuando se conozca. Logo de Acerca en el encabezado. El logo embebido en los SVG es un recorte raster de la captura aportada de DA-01B, sólo de referencia; reemplazarlo por el asset oficial del repositorio o por el original del propietario antes de preparar una interfaz final. El icono H de Constructora Horizonte es ficticio, no un logo corporativo real. Los colores empresariales se limitan a superficies de marca y deben tener contraste; no reemplazan estados semánticos ni crean un segundo tema global. Evitar repetir la tarjeta de organización.

## 3. Divulgación progresiva (D-056)

- La entrada ordinaria se realiza con una sola acción explícita después de mostrar identidad mínima, centro, estado de jornada, hora de referencia, validaciones y red cuando sean relevantes. No registrar por escanear NFC/QR, GET, abrir una página, instalar la PWA o aceptar ubicación.
- El evento sugerido nunca es una obligación; "Elegir otro marcaje" abre opciones permitidas. Durante una jornada, descanso, salida y cambio de obra opcional deben seguir siendo accesibles. No saturar el checador con ajustes de gerencia.
- Preferencias y parámetros avanzados, donde procedan, utilizan engrane con texto y nombre accesible; no incluirlo sólo por decoración. En el flujo directo de checado no se necesita un engrane para completar la tarea. El portal autenticado ofrecerá opciones de dispositivos, privacidad y preferencias en el recorrido correspondiente.
- Mantener visibles los errores, incertidumbre, cola local, permiso expirado, derechos y contingencias. No esconderlos detrás de un menú. Los controles deben tener autorización real en servidor; ocultar UI no es seguridad.
- Estados semánticos identificables mediante texto e icono, no sólo color. Foco de teclado, retorno de foco, reducción de movimiento, reflow sin scroll horizontal y área táctil suficiente se verificarán en implementación. Los SVG son estáticos.

## 4. Inventario y trazabilidad

Todos los archivos en `ux/mockups/checado_movil/`. Las hojas de revisión PNG se encuentran en la raíz del paquete. Las escenas son ficticias e independientes (por ejemplo, los tres recibos de puntualidad son alternativas, no tres entradas de una misma jornada). En las pantallas figura DEMO. No se solicita geolocalización ni se emiten QR, tokens, registros o folios reales.

| Archivo SVG | Referencia / comportamiento |
|---|---|
| `UI-CH-001_v01_mockup_entrada.svg` | UI-CH-001, FL-06/07, RF-MAR: entrada explícita; hora sólo orientativa; validaciones se revalidan al enviar. |
| `UI-CH-001_v01_mockup_eventos.svg` | UI-CH-001; descanso, salida y cambio de centro D-054, sin dividir jornada. |
| `UI-CH-001_v01_mockup_sin_vincular.svg` | D-015, FL-05/06: iniciar sesión y vincular o solicitar ayuda; no hay marcaje. |
| `UI-CH-002_v01_mockup_solicitud.svg` | FL-09, RF-GEO: petición puntual si exige política; no rastreo continuo. |
| `UI-CH-002_v01_mockup_indeterminada.svg` | FL-09/11: precisión insuficiente ilustrativa; no confirmar, reintentar o acudir a alternativa autorizada. |
| `UI-CH-003_v02_mockup_temprano.svg` | D-058 candidata: mensaje positivo, folio después de commit, hora del servidor. |
| `UI-CH-003_v02_mockup_tolerancia.svg` | D-052/058: 7 min tras 07:00 dentro de tolerancia ilustrativa de 10 min, hora real intacta. |
| `UI-CH-003_v02_mockup_tardanza.svg` | D-052/058: advertencia privada y objetiva por 15 min, éxito de persistencia independiente. |
| `UI-DES-001_v01_mockup_abierto.svg` | D-032/051: 20 min cerrados + 27:36 abiertos; total 47:36 y saldo 12:24 de bolsa de 60. No es clasificación de tiempo efectivo. |
| `UI-CH-001_v02_mockup_salida_anticipada.svg` | D-058: confirmación explícita; cancelar no registra; confirmar no bloquea salida real. |
| `UI-CH-003_v01_mockup_sin_respuesta.svg` | Pérdida de respuesta: sin folio ficticio, verificar o reintentar la misma solicitud idempotente. |
| `UI-OFF-001_v01_mockup_individual.svg` | D-055 / RF-OFF-001: preparación online sólo si empresa/identidad/dispositivo elegibles; no descarga padrón. |
| `UI-OFF-002_v01_mockup_individual.svg` | D-055 / RF-OFF-002/003: acuse local tras escritura; hora declarada, referencia local y cola; no equivale a confirmación del servidor. |

Los detalles de autorización, TTL, contratos HTTP, almacenamiento local y mecanismos de sincronización siguen sujetos a diseño técnico y pruebas. El modo personal offline será posterior al ensayo de residente según D-046/055. No generar QR dinámico sin conexión. La apariencia no presupone compatibilidad universal de NFC, GPS o instalación PWA. El horario 07:00–17:00, la tolerancia de 10 min, el nombre de obra y la bolsa de 60 min son ejemplos, no configuraciones obligatorias.

## 5. Estados y navegación

```mermaid
flowchart TD
 A[QR o NFC identifica punto] --> B{Navegador autorizado}
 B -- No --> C[Inicio de sesión y vinculación o alternativa]
 B -- Sí --> D{Ubicación exigida}
 D -- Sí --> E[Solicitud puntual]
 E --> F{Resultado compatible}
 F -- No --> G[Reintentar o solicitar alternativa]
 F -- Sí --> H[Mostrar acción sugerida]
 D -- No --> H
 H --> I[Confirmar evento por POST]
 I --> J{Resultado de persistencia}
 J -- Confirmado --> K[Hora servidor y folio; clasificación separada]
 J -- Sin respuesta --> L[Consultar o reintentar misma solicitud]
 J -- Rechazado --> G
```

El acuse de captura local es un recorrido distinto, condicionado a preparación offline válida y escritura local exitosa. No deducir que una petición online sin respuesta se convirtió en captura offline válida. Se requiere reconciliación del UUID al restablecer conexión. El botón para consultar el espacio laboral abre el flujo de sesión existente; la cookie laboral no concede acceso privado al historial. La clasificación de puntualidad no modifica el evento registrado y puede quedar indeterminada si hay datos incompletos, excepciones o pendientes. Una advertencia de salida anticipada no es una sanción ni una prohibición de marcar salida. Para descansos flexibles, el reloj y saldo ilustrados son estimaciones visuales: el servidor calculará según reglas y datos reales; no cerrar descansos automáticamente ni descontar los programados que no se tomaron.

## 6. Criterios de aceptación de UX para una futura implementación

1. Acciones habituales legibles y utilizables sin acceder a preferencias avanzadas; errores y estados visibles en 320, 390, tablet y escritorio; probar textos largos y zoom.
2. Un marcaje confirmado se distingue de uno local pendiente, de una solicitud sin respuesta y de un rechazo. Mostrar folio únicamente después de persistencia de servidor.
3. Reintentos, doble toque, red interrumpida y regreso a la página no duplican registros; guardar/consultar la misma intención con identidad estable.
4. Verificar identidad, sesión de otra persona, revocación, ubicación, autorización por relación/empresa y políticas vigentes. No inferir seguridad por un icono verde.
5. Verificar estados sin vinculación, sin GPS, denegación de permiso, ubicación indeterminada, baja, turnos nocturnos y cambios de obra. Alternativa visible cuando el checado normal no es posible.
6. Comprobar hora real, tolerancia y excepciones sin redondeo ni sanciones automáticas. No felicitar por tiempo extra. Los mensajes de D-058 se someterán a aprobación.
7. Validar accesibilidad y marca real, y reemplazar todo recurso ficticio por datos de fuente autorizada al implementar. Pruebas en dispositivos reales y simulaciones aisladas, no contra cuentas reales sin autorización.

## 7. Entrega y siguiente recorrido

Se incluyen 13 SVG de 390 × 844, tres hojas PNG de revisión y un JSON de tokens candidatos. Los gráficos fueron renderizados individualmente y revisados en conjunto; importación Figma, prototipo navegable y pruebas en teléfonos quedan pendientes. Los SVG conservan elementos y textos editables; el logo de referencia es raster y las fuentes pueden sustituirse al importar. No son componentes nativos de Figma. No se modifica el inventario anterior de 68 wireframes ni se sobrescribe ningún archivo existente. Si se aprueba este sistema visual, el siguiente lote abarcará portal del residente, kiosco, captura asistida, QR dinámico y preparación/sincronización offline del residente; después dashboard empresarial, jornadas y evidencia. Codex está ocupado con infraestructura: no debe interrumpirse ni recibir autorizaciones nuevas por la existencia de estos mockups. Incorporar referencias a la documentación cuando concluya la actividad en curso, conservando los IDs.
