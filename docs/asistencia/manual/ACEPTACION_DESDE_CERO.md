# Empresa ficticia desde cero — aceptación local

29/11/2026 · Laravel real, esquema 91 · #2563EB 🧪 · **Sólo local, no publicado**.

## Abrir y conservar tus datos

Abre http://localhost:8810/evaluacion-local. La cuenta inicial está en el archivo privado `%LOCALAPPDATA%\Acerca\aceptacion-checador\owner\ACCESOS_PRIVADOS.txt`. No copies claves a capturas ni a Git. El entorno se entrega con un administrador ficticio y **ninguna organización**; la empresa Aurora de las imágenes sólo existe en otra instancia de verificación.

En PowerShell:

```powershell
Set-Location C:\xampp\htdocs\acerca\site
& .\scripts\acceptance-review\Start-Acceptance.ps1
# Al terminar:
& .\scripts\acceptance-review\Stop-Acceptance.ps1
# Otro día: repite Start-Acceptance.ps1 y abre la misma URL.
```

Si el puerto ya está ocupado, el lanzador se detiene sin reemplazar procesos. Si el entorno ya está abierto, úsalo; no necesitas iniciarlo otra vez. Conserva la carpeta privada completa, el mismo origen `localhost:8810` y los datos del navegador. No borres SQLite, APP_KEY, perfiles o IndexedDB. Las migraciones sólo se ejecutan en la primera inicialización autorizada; no hay reset ni migración automática al reabrir.

## Recorrido manual

1. Ingresa con el administrador del archivo privado; en el login elige la modalidad Nombre de usuario. En **Operación → Control de asistencia**, entre Agenda y Fidelización cuando esas opciones estén autorizadas, abre **Incorporar empresa ficticia**. El punto de incorporación no concede consulta de expedientes.
2. Crea tu organización con «Ficticia» en el nombre y un código nuevo. Confirma el uso exclusivo de datos inventados.
3. Pulsa **Habilitar evaluación** y confirma. Sólo esta organización entra en la lista local autorizada.
4. **Designar responsable** crea una cuenta distinta con nombre/usuario/contraseña ficticios que tú elijas y facultades explícitas durante 30 días. Guarda sus datos privadamente. Cierra sesión e ingresa como responsable. No hay permisos laborales implícitos por ser administrador comercial.

[Incorporación local vacía — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

5. En **Equipo → Entidades patronales**, crea la identidad patronal y su fecha de vigencia.
6. En **Organización → Obras, puntos y placas**, abre **Administrar aviso y recibos** junto a la patronal. Escribe un texto ficticio, guarda borrador, revísalo y publica confirmando su fecha. Recibir el aviso no es conformidad con jornadas.
7. En **Organización → Horarios**, crea el horario general. Antes de tener trabajadores puedes **Guardar borrador sin asignar**. Configura días, entrada/salida y modalidad sin descanso, fija o flexible. Para el turno nocturno indica salida al día siguiente. La configuración de horarios corresponde a **5.09**.
8. En **Equipo → Empleados**, crea una persona ficticia; número automático es la opción simple. Puedes agregar patronal e inicio de relación en el mismo formulario. La cuenta y el correo no son obligatorios.
9. Regresa a Horarios, edita el borrador, elige **Guardar y asignar**, selecciona al trabajador y revisa el efecto antes de guardar. Las nuevas vigencias se programan hacia adelante; el horario puede no regir los marcajes de hoy. No cambies el reloj para probarlo. Una relación puede existir sin horario.

[Equipo y funciones agrupadas — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

10. Crea la obra o centro, agrega punto físico y crea su placa. Establece centros específicos con vigencia o cualquier centro activo de la misma patronal para la relación. Abre la placa desde su enlace. En este entorno loopback un teléfono externo no puede abrir la URL: QR/NFC físico requiere un alcance posterior autorizado, no expongas el servidor a la red.
11. En **Equipo → Invitaciones y accesos → Incorporación**, elige el registro existente del trabajador, canal QR y confirma la comprobación. Entrega su enlace temporal sólo al titular ficticio en **otro perfil de navegador**. No incluyas el QR de invitación en capturas públicas. El titular crea su cuenta y acepta la incorporación personalmente; no reutilices la sesión del responsable.
12. Como responsable, abre la ficha, comprueba al titular y **Propón asociación comprobada**. Como trabajador, en **Mi expediente**, acepta con su contraseña. Lee el aviso en **Mis avisos y recibos** y registra su recepción.
13. Como trabajador, en **Mi navegador de checado**, solicita vinculación supervisada. Conserva esa sesión y navegador abiertos. Desde **otra sesión/perfil**, el responsable abre **Operación → Vinculaciones** y autoriza. El titular actualiza el estado y finaliza en el navegador original. Si cierras esa sesión durante la solicitud, solicita otra; no trasplantes cookies.
14. Abre la placa en el navegador vinculado. Registra entrada → descanso → regreso → salida. Los botones siguen el estado del servidor, sin recargar tras confirmar. Si falta la respuesta, **Consultar o reintentar el mismo checado** conserva su identidad; no abras otro intento para sustituirlo. Consulta comprobantes e historial. La credencial laboral tiene revocación independiente del logout.

[Estado y botones móviles — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

15. En **Revisión → Jornadas**, el responsable actualiza el cálculo; el trabajador consulta Mis jornadas. En Mis aclaraciones puede reportar un hecho y proponer horas explícitas. El responsable revisa originales/impacto y admite o rechaza. No se permite resolver el ajuste de la propia relación. La corrección de estado es una acción separada; no hay nómina ni conformidad bilateral.
16. Activa una terminal **portátil** en Operación → Terminales. Desde Captura colectiva y offline consulta trabajadores, selecciona y prepara con conexión. Online registra el lote y revisa cada comprobante. Offline conserva el navegador abierto, captura hechos y reconecta para sincronizar. **Recibido pendiente de revisión no equivale a incorporado**. Una revisora con facultades independientes abre Conciliación, selecciona conjuntos compatibles, revisa Antes/Después y confirma admisión. Vuelve al dispositivo y sincroniza para recuperar recibos actualizados. Para probar con roles separados puedes designar otra responsable ficticia desde el incorporador.

[Conciliación con impacto explícito — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Navegar con seguridad

Los formularios modificados, comandos sin respuesta y continuidad offline muestran una confirmación interna al salir. «Seguir aquí» conserva la pantalla. Al guardar correctamente desaparece el aviso correspondiente. Lo guardado durablemente en IndexedDB permanece; una recarga offline puede impedir **nuevas** capturas hasta revalidar. El navegador decide el texto del aviso de cierre/recarga; en móviles puede no ejecutarlo. No es una garantía de recuperación.

No se guardan contraseñas/PIN/cookies en borradores. Tras un resultado desconocido de revisión, consulta el caso y su historial antes de repetir; no supongas fracaso ni admisión. Las preferencias de avisos sólo ofrecen ensayo simulado; no se enviarán Web Push reales.

## Guion para tutoriales

Graba en la instancia del propietario con tus datos ficticios: (A) entrada del incorporador y tres pasos explícitos; (B) responsable crea patronal/aviso/horario/trabajador; (C) dos perfiles simultáneos para invitación, aceptación y vinculación; (D) cuatro marcajes y recuperación de respuesta; (E) aclaración y revisión independiente; (F) captura colectiva, desconexión, sincronización y conciliación. Oculta contraseñas, invitaciones y cookies. Muestra «Sólo local» y distingue previsto, declarado, recibido e incorporado. No presentes fases futuras, nómina ni envío real de avisos como disponibles.


## Refinamiento de configuración inicial (copia 8820)

Consultar [Configuración inicial UX](CONFIGURACION_INICIAL_UX.md). Estos ajustes sólo están en la copia aislada; no cambian la evaluación original en 8810 ni la disponibilidad de DEMO.
