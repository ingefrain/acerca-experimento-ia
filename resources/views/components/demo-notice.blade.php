<aside id="acerca-demo-banner" aria-label="Identificación de entorno">Entorno de demostración <a href="https://acerca.mx">Servicio comercial en acerca.mx</a></aside>
<dialog id="acerca-demo-dialog" aria-labelledby="acerca-demo-title" aria-describedby="acerca-demo-description">
    <img src="{{ asset('assets/brand/logo-acerca.png') }}" alt="ACERCA" width="240" height="77">
    <h2 id="acerca-demo-title">Estás explorando una demostración</h2>
    <p id="acerca-demo-description">Este sitio es una versión de demostración de ACERCA. Puedes explorar sus funcionalidades, pero este entorno no es el servicio comercial.</p>
    <div class="acerca-demo-actions"><button type="button" id="acerca-demo-continue" autofocus>Seguir en la demo</button><a href="https://acerca.mx">Ir a acerca.mx</a></div>
</dialog>
<script src="{{ asset('assets/demo/site.js') }}?v={{ filemtime(public_path('assets/demo/site.js')) }}" defer></script>
