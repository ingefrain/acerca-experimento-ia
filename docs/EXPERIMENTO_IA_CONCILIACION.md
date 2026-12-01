# Conciliación de fuentes

Base master local y remoto comprobada: `31dc175023d6ce4b535638fba525810ae59e524c`.

Selección inicial por archivo: {'original': 1581, 'refined': 146, 'profiles': 135}; 1862 archivos elegibles; cero conflictos pendientes.

La comparación utilizó HEAD como base y, para el refinamiento, los hashes `expected_original_sha256` de su inventario de incorporación. Los cambios de aplicación divergentes respecto de HEAD descienden de esa base original comprobada. Los documentos divergentes eran ampliaciones sin eliminación de líneas; se conservó el documento ampliado. La capa de perfiles se incorporó sólo desde su manifiesto de implementación y contrastando su baseline refinado. No se sustituyeron árboles enteros.

El laboratorio de perfiles está terminado: contrato 91→94, informe y matriz P01–P60, pruebas SQLite/PostgreSQL y capturas. Su incorporación en este checkpoint no incorpora cambios a 8830 ni habilita un entorno publicado. Las únicas adaptaciones posteriores son aislamiento/instalación experimental, documentación, galería, verificadores, exclusiones y marcador del checkpoint.

Se conserva la secuencia de 94 migraciones. Las tres últimas son las de perfiles; no se modifican las 91 anteriores. Los informes históricos de fases 5.11 y perfiles que decían «sólo diseñado» deben leerse con sus adendas posteriores de implementación.

La regresión ampliada detectó dos plantillas propias de paginación inicialmente omitidas por la exclusión de directorios llamados vendor; ambas se recuperaron por archivo y son idénticas en refinamiento y perfiles. Se acotó WebPushMigrationTest a su migración 90→91; no se eliminó ninguna aserción y la actualización 91→94 continúa cubierta por PersistentProfilesUpgradeTest. Dependencias generadas en public/assets/vendor se reconstruyen con npm y se excluyen del paquete.
