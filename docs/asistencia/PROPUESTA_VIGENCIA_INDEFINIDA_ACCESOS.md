# Propuesta de accesos administrativos sin vencimiento

30/11/2026 · Propuesta pendiente, no implementada. No se crearon ni ejecutaron migraciones. Esquema local actual 91.

## Evidencia y decisión

`2026_11_29_000015_create_labor_privacy_and_authority.php` exige `labor_authorities.expires_at NOT NULL` y `expires_at > created_at`, tanto en SQLite como PostgreSQL. PRAGMA del laboratorio confirma NOT NULL ([evidencia — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)). PostgreSQL se revisó en el DDL fuente; no hubo conexión ni ejecución PostgreSQL en este incremento.

`LaborAuthorities`, `LaborControl::live`, `AuthorityExpiry`, resúmenes de acceso y `OfflineAuthorization` suponen fecha finita. Aceptar null únicamente en el formulario sería incorrecto. El criterio funcional solicitado necesita ampliar contrato y consumidores, no una fecha arbitrariamente lejana.

## Contrato propuesto

Una migración futura, provisionalmente 000031 / **91→92** si no se intercalan otras, exclusivamente para `labor_authorities.expires_at`: NULL significa sin vencimiento propio; CHECK `(expires_at IS NULL OR expires_at > created_at)`. Conservar campos, IDs, padres, scopes, auditoría, índices y restricciones. Ninguna fila existente cambia de fecha ni se renueva automáticamente.

En PostgreSQL: quitar NOT NULL y sustituir únicamente el CHECK correspondiente con nombre explícito y validación. En SQLite, preparar reconstrucción compatible si ALTER no permite conservar el contrato: copiar todos los registros/IDs, restaurar índices, claves y triggers (incluidos los de centros de 000017), verificar referencias entrantes como `labor_binding_requests`, secuencias y `foreign_key_check`. Sellar ensayos de preservación en SQLite y PostgreSQL 18.7 desechables antes de solicitar ejecución persistente. No hay migración generada ni autorización implícita para aplicarla a aceptación.

## Vigencia efectiva y delegación

Cuenta activa/habilitada, organización/ámbito válidos, concesión no revocada y toda la cadena ascendiente vigente siguen siendo obligatorios. El fin efectivo es el mínimo de las fechas finitas de la cadena; sólo es indefinido si ninguna tiene límite. Ciclos o padres inválidos rechazan autorización.

Un hijo sin vencimiento sólo puede concederse si su origen tiene vigencia efectiva indefinida. Un hijo finito no puede superar el mínimo finito de los ascendientes. Revocar un padre deja sin efecto toda la descendencia; concesiones independientes se conservan. No actualizar originales para representar este cálculo.

Los operadores de incorporación conservan su ventana finita: habilita el acto de conceder, no crea una facultad indefinida ni se convierte silenciosamente en padre de una concesión. Invitaciones, sesiones, credenciales, terminales, revisiones selladas y paquetes offline conservan sus límites actuales.

## Servicios e interfaz

- Validación explícita `indefinite` / `day` / `instant`; no inferir indefinido por campo ausente. Normalizar a null sólo tras autorización y comprobación de ascendientes.
- Actualizar consultas y `LaborControl::live` para comprobar fecha sólo si existe. Evitar interpretar null como ahora.
- `AuthorityExpiry`, `AuthorityProfiles` y revisiones de `AuthorityAccess`: efecto y fingerprints incluyen el modo; mismo control de cuenta/ámbito, autoasignación, deduplicación y revisión concurrente.
- `OfflineAuthorization`: ignorar sólo el null de una autoridad al calcular el mínimo; conservar siempre los límites finitos del paquete, dispositivo, terminal y contexto. Nunca generar autorización offline indefinida.
- Resumen por concesión/ámbito: «Hasta que sea revocado» sólo si toda su cadena lo permite. Combinación finita/indefinida: mostrar ambas, no declarar toda la cuenta permanente.
- Alta ordinaria: opción preferente «Hasta que sea revocado», fecha opcional e instante avanzado. Facultades extraordinarias siguen requiriendo concesión expresa; proponer límite finito visible cuando proceda, sin cambiar el catálogo de permisos.
- No convertir automáticamente las 35 concesiones iniciales ni las incorporadas después. Modificar una vigencia existente requerirá operación explícita, efecto previo y auditoría, sin reescribir historia.

## Matriz mínima de validación futura

| Caso | Resultado exigido |
| --- | --- |
| Ordinaria sin fecha / finita / instante | Semántica clara y validación servidor |
| Padre finito + hijo indefinido | Rechazo |
| Padre indefinido + hijo finito | Respeta fin del hijo |
| Cadena mixta, revocación, ciclo | Mínimo efectivo, revocación transitiva, ciclo inválido |
| Cuenta desactivada / otra organización | Denegado aunque no haya fecha |
| Perfil ya cubierto | Sin duplicación ni renovación |
| Offline / invitaciones / dispositivos | Límites finitos anteriores conservados |
| Actualización SQLite y PostgreSQL 18.7 | Filas, IDs, fechas, padres, índices, triggers y referencias preservados |
| Revisión obsoleta / simultánea | Revalidación y rechazo sin cambios parciales |

Recuperación: preparar primero artefactos y compatibilidad de código. Tras guardar null, el código anterior que lo interpreta como fecha no es recuperación compatible. No sustituir null con una fecha inventada ni ejecutar un down destructivo; detener y aplicar plan explícito compatible, sin restauración automática.

Pendiente: autorización de implementación/migración local y posterior autorización separada de ejecución persistente. Las demás mejoras de UX ya están aplicadas sin esta ampliación.

## Diseño conjunto posterior — 30/11/2026

La nueva [arquitectura de perfiles y grupos](PROPUESTA_ARQUITECTURA_PERFILES_Y_GRUPOS.md) integra esta propuesta. Para aprobar el alcance conjunto, usar exclusivamente su prompt final y contrato previsto 91→94; el 91→92 de este documento describe la alternativa aislada anterior, no una migración creada ni ejecutada. Continúan sin implementarse ambos diseños.
