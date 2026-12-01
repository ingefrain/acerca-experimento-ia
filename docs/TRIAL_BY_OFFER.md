# Catálogo de lanzamiento y prueba por oferta

Implementación local; requiere publicación y autorización separadas para cada entorno.

## Catálogo

Básico $399: Agenda 1, Fidelización 500, Micrositio, Smart Links, Reseñas NFC y Leads.
Pro $799: Agenda 10, Fidelización explícitamente ilimitada y las mismas cuatro soluciones digitales.
Ambos excluyen Menú digital y Fichas de producto. NFC no incluye dispositivos físicos.

Las doce ofertas individuales existentes conservan sus precios y capacidades:
Agenda 1/$249, 3/$349, 10/$599; Fidelización 500/$99, 1,000/$149 e ilimitado/$249;
Fichas 100/$99, 500/$199, 2,000/$349; Menú 1,000/$129, 5,000/$229 e ilimitado/$349.
Las visualizaciones de Menú todavía no se miden ni bloquean.
Smart Links y Reseñas tienen referencia interna de $79, sin oferta individual.
Leads permanece incluido. Un Micrositio individual de $149 es compatible con Plan
y sus inclusiones, pero se deja como propuesta, sin crear otra oferta todavía.

El inicializador confirmado actualiza únicamente las definiciones de paquetes,
desactiva Presencia y Conversión para nuevas contrataciones y conserva sus registros.
No modifica suscripciones, snapshots, cargos, pagos ni operaciones de proveedor.

Procedimiento para un despliegue posterior autorizado, después del respaldo y preflight:

```sh
php artisan migrate --force
php artisan commercial:initialize-offers --confirm --packages --trial
```

Revisar previamente todas las migraciones pendientes; las nuevas de esta cadena son
000013 (sustituciones pendientes) y 000014 (oferta de prueba). No ejecutar fixtures
para preparar un catálogo remoto.

## Tres conceptos independientes

- Prueba: una por organización, precio cero, fechas de servidor y vencimiento original a 30 días.
- Oferta evaluada: `trial_offer_plan_id` y `trial_offer_revision`; determina el snapshot operativo.
- Contratación futura: `trial_subscription_id`; primera mensualidad pendiente, activación sólo con pago confirmado.

El alta ordinaria exige seleccionar una oferta mensual activa con soluciones.
No crea cargos, pagos ni contratación futura. El plan interno de prueba sigue siendo
un contenedor de precio cero: sus inclusiones generales no se aplican a nuevas altas.

Cambiar la evaluación exige confirmación, motivo y revisión vigente. Se bloquea la
organización y la prueba en una transacción; se conservan los snapshots anterior y
nuevo en el historial existente (`organization_notes`), con responsable y fecha.
No cambia fechas, precio cero ni contratación futura. Las solicitudes obsoletas se
rechazan y repetir la misma operación no crea otra revisión.

Cambiar la contratación futura conserva la corrección de sustitución: sólo sin
pagos ni operaciones de checkout, cancelando el cargo y contrato anterior con historial.
Nunca cambia la oferta evaluada. El pago anticipado conserva la cobertura de prueba.

Las pruebas históricas permanecen sin `trial_offer_plan_id` y conservan su snapshot;
no reciben automáticamente el nuevo modo ni cambios de herramientas.

## Accesos y datos

El sidebar operativo utiliza la cobertura efectiva. Las rutas de escritura y
formularios operativos requieren esa misma cobertura; cuotas de Agenda,
Fidelización y Fichas reutilizan sus controles y bloqueos de organización.
Reducir capacidades no elimina datos, reservas, imágenes, Leads ni recompensas.

Mi plan ofrece accesos a información histórica, limitados a consultas de listado,
detalle y calendario. Se comprueban organización, membresía y cobertura anterior;
no habilitan altas, edición, visitas, canjes, QR ni otras operaciones del servicio retirado.
Las revisiones anteriores de evaluación se recuperan del historial existente.

No hay cobros automáticos al vencer. Sin pago confirmado se conservan los datos
y se bloquean operaciones y recursos públicos de servicios sin cobertura.
