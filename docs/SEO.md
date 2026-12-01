# SEO público de ACERCA

## Inventario y generación

Antes del cambio, `resources/views/layouts/public.blade.php` ya emitía title,
description, canonical, Open Graph, Twitter Cards, image_src e itemprop. Las vistas
landing, microsites, menus, booking, legal y demo aportaban valores; el layout
aplicaba valores corporativos por defecto y obtenía la canónica de la petición.
`SiteIdentity` omitía la canónica y añadía noindex y aviso visual en DEMO.
`public/robots.txt` era estático y permitía todo el rastreo.

Se conserva el layout como único emisor de metadatos. `PublicSeo` centraliza la
resolución de URL, valores por defecto, identidad corporativa, JSON-LD y política
de indexación. `config/seo.php` contiene el catálogo de páginas comerciales por
nombre de ruta, su título, descripción y participación en sitemap. Actualmente
la única página comercial independiente es la portada; sus secciones con anclas
no son páginas adicionales.

Las vistas dinámicas conservan sus títulos, descripciones e imágenes provenientes
del negocio o documento. Menús y micrositios identifican la organización en el
título y en descripciones de respaldo. No reciben el texto comercial de la
portada ni JSON-LD Organization/WebSite de ACERCA. Se conservan las imágenes
corporativas existentes como respaldo donde ya se utilizaban; las imágenes de
micrositios y productos tienen prioridad.

## Entornos y URLs

- Producción: identidad válida, modo production, APP_ENV production y APP_URL
  con host acerca.mx o www.acerca.mx. Las pruebas permiten simular este caso.
  La base canónica es https://acerca.mx.
- Desarrollo: URLs obtenidas de APP_URL, incluido su subdirectorio, sin insertar
  hosts locales en las plantillas o el catálogo SEO. Respuestas noindex.
- DEMO: conserva SitePolicy y SiteIdentity, aviso visual y noindex/nofollow;
  no genera canónica ni JSON-LD corporativo.
- Las URLs SEO no dependen del Host recibido ni incluyen query strings.
  Las confirmaciones y verificaciones de agenda no publican referencias o tokens
  en og:url, Twitter o itemprop, ni incluyen canónica.

## Indexación y sitemaps

`/robots.txt` ahora es una ruta de Laravel. Se elimina el archivo estático para
que no evite la política por entorno. Producción permite rastrear y anuncia
`/sitemap.xml`. DEMO público (efra.biz, identidad demo válida y APP_ENV production)
permite rastrear mediante `Allow: /`, sin anunciar sitemap, y conserva globalmente
`X-Robots-Tag: noindex, nofollow` y la etiqueta equivalente en HTML. Testing puede
simular esta identidad. Local y otros entornos no públicos mantienen `Disallow: /`
y noindex, incluso si se configura accidentalmente un dominio público.

Esta separación sigue la [documentación oficial de Google sobre noindex](https://developers.google.com/search/docs/crawling-indexing/block-indexing),
consultada el 2 de noviembre de 2026: bloquear el rastreo puede impedir que Google
lea noindex y no garantiza que desaparezca la URL de los resultados. Robots no es
un mecanismo de autorización. Se conservan autenticación, autorización, sesiones,
restricciones por organización y rechazo de hosts incompatibles; Allow no publica
datos privados ni elimina esos controles.

El índice enlaza `/sitemap-commercial.xml`. Solo incluye las páginas del catálogo
marcadas para sitemap. En local y DEMO ambos XML están vacíos. No se inventan
fechas de modificación. No se enumeran organizaciones: su disponibilidad depende
de activación, suscripción y acceso a soluciones. Tampoco se incluyen documentos
legales que puedan no estar publicados, páginas privadas ni demostraciones.

La prueba del XML en producción exige exactamente `https://acerca.mx/`. Otra prueba
inyecta únicamente en memoria una página comercial ficticia en `seo.pages` y
verifica su incorporación al sitemap y resolución de metadatos sin cambiar el
controlador. También verifica la exclusión de entradas con `sitemap: false`.
No se crean páginas comerciales nuevas: el catálogo real sigue incluyendo solo
la portada. Las futuras entradas se deberán aprobar como páginas públicas
comerciales; el catálogo es una lista explícita, no un descubridor de rutas o datos.

La cabecera X-Robots-Tag excluye accesos privados, autenticación, fidelización,
redirecciones por código, pasos privados de agenda, demos y respuestas de error.
Se conservan restricciones adicionales existentes, como noarchive. Producción
permite indexar páginas públicas disponibles de organizaciones. Permitir el
rastreo de URLs privadas no concede acceso: conserva la autenticación y permite
que los buscadores lean noindex en las respuestas.

JSON-LD solo declara nombre ACERCA, URL, logotipo existente, idioma del sitio y
relación Organization/WebSite. No añade razón social, domicilio, teléfono,
perfiles sociales, buscador ni datos comerciales no verificados. No se añaden
meta keywords.

## Verificación local

`php vendor/bin/phpunit tests/Feature/PublicSeoTest.php` comprueba duplicaciones,
dominios, query strings, imágenes existentes, JSON-LD, separación de DEMO,
robots/sitemaps, vistas reales de organizaciones y URLs privadas de agenda.

### Revisión final de fase 1 — 2 de noviembre de 2026

La limitación inicial de SQLite se evita ejecutando las regresiones en PostgreSQL
local. La migración 2026_10_26_000002_create_loyalty_bindings permanece intacta.

Comando reproducible:

```powershell
php tests/Support/run-seo-postgres.php --log-junit storage/logs/seo-phase1-postgres-final.xml
```

El runner lee exclusivamente `.env.testing`, sin imprimir ni copiar credenciales.
Verifica por SELECT la base `acerca_test`, usuario `acerca_test_runner`, dirección
`127.0.0.1` y puerto `5432`. No usa `.env` de desarrollo para conectarse. Crea un
esquema aleatorio nuevo `agenda_test_<12 hex>` sin `IF NOT EXISTS`; antes de cada
prueba, TestCase fija y verifica ese esquema como único search_path, instala la
protección de conexiones existente y bloquea solicitudes HTTP externas no simuladas.
Las migraciones y RefreshDatabase operan únicamente sobre el esquema recién creado.
Se eliminan al finalizar solo ese esquema y sus objetos. No se elimina, recrea ni
sobrescribe ninguna base o esquema preexistente. Las notificaciones se desactivan,
sesión/caché usan array y el correo usa el transportador de pruebas.

Se comprobó además que ejecutar directamente `phpunit.seo-postgres.xml` sin el
runner es rechazado por el bootstrap antes de iniciar pruebas o migraciones.

La primera corrida PostgreSQL ejecutó 180 pruebas y 1,620 aserciones: 176 aprobadas,
2 fallas y 2 errores. Se corrigieron exclusivamente estas pruebas de regresión:

- MenuTest esperaba el texto anterior «Copiar URL»; ahora verifica el control
  `data-public-copy`, el enlace correcto y la etiqueta existente «Copiar enlace».
- PublicPagesAndQrTest buscaba la frase del encabezado como texto HTML contiguo;
  ahora comprueba el contenido del h1 con DOM, respetando el span de presentación.
- PublicServiceAccessTest enviaba un texto arbitrario a idempotency_key de tipo
  UUID; ahora usa un UUID válido de fixture.
- ProductLeadTest provocaba restricciones de integridad sin recuperar la
  transacción abortada. Ahora usa savepoints mediante DB::transaction y exige
  SQLSTATE clase 23 para cada violación, conservando la prueba de aislamiento y
  duplicación. No se modificaron restricciones ni lógica de negocio.

Resultado final PostgreSQL: **188 pruebas aprobadas, 1,686 aserciones, 0 fallas,
0 errores y 0 pruebas omitidas**, en 49.272 segundos.

| Suite | Pruebas aprobadas | Aserciones |
| --- | ---: | ---: |
| PublicSeoTest | 11 | 155 |
| SiteIdentityTest | 17 | 61 |
| MicrositeBrandingTest | 9 | 71 |
| MenuTest | 10 | 64 |
| AgendaBookingTest | 15 | 148 |
| AgendaAvailabilityTest | 11 | 43 |
| AgendaCustomerConfirmationTest | 8 | 68 |
| PasswordRecoveryTest | 7 | 46 |
| RememberLoginTest | 8 | 51 |
| AccountActivationTest | 10 | 93 |
| PublicPagesAndQrTest | 4 | 28 |
| PublicServiceAccessTest | 9 | 160 |
| LegalPrivacyTest | 20 | 196 |
| SmartLinkRedirectTest | 6 | 17 |
| MicrositeTest | 7 | 33 |
| ProductLeadTest | 22 | 189 |
| SaasIsolationTest | 13 | 258 |
| TestEnvironmentIsolationTest | 1 | 5 |

Evidencias locales: `storage/logs/seo-phase1-postgres.xml` y `.log` para la primera
corrida; `storage/logs/seo-phase1-postgres-final.xml` y `.log` para la definitiva.
Los resultados definitivos incluyen las cuatro pruebas inicialmente fallidas y
la suite adicional RememberLoginTest. No quedan fallas pendientes en esta selección.

Los esquemas creados fueron `agenda_test_a9f7b2ba88bd` y
`agenda_test_9aba7604ce9a`. Una consulta posterior a pg_namespace confirmó **cero**
esquemas restantes con esos nombres. También se verificó que el usuario dedicado
no es superusuario ni puede crear bases o roles. No se cambió ningún permiso.

No ejecutado en esta fase: la totalidad de las suites ajenas al SEO, los runners
independientes de concurrencia/billing/fidelización, pruebas de navegador visual,
SMTP o pagos reales, rastreo real por Google/Search Console y comprobaciones HTTP
en los servidores publicados. Los resultados de producción y DEMO corresponden
a simulaciones locales de identidad y peticiones a la aplicación. La indexación
real y las reglas del servidor que sirve archivos estáticos no pueden confirmarse
mediante estas pruebas; requerirán una validación posterior autorizada.

`git diff --check` terminó sin errores de whitespace. No se iniciaron nuevas
páginas comerciales, ni se hicieron push, merge o despliegue. La fase queda
preparada para revisión, sin ejecutar acciones adicionales.

Trabajo exclusivamente local, sin push ni despliegue. Marcador local actualizado
a 🔎 / #7C3AED. En una publicación futura autorizada se deberá comprobar que el
servidor enrute robots.txt y los sitemaps a Laravel, además de verificar la
configuración efectiva y el marcador conforme a AGENTS.md.
