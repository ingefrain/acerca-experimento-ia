<details class="geo-preview" data-geo-preview @if($geoPreviewOpen??false) open @endif>
<summary>Ubicación aproximada <span data-geo-status>Sin consultar</span></summary>
<p class="labor-hint">Esquema local, no mapa cartográfico. No certifica presencia. El servidor evalúa el checado.</p>
<svg data-geo-drawing viewBox="0 0 300 240" role="img" aria-label="Esquema de punto autorizado, radio y precisión del dispositivo" hidden>
<path d="M150 24v192M30 120h240" class="geo-axis"/>
<circle data-geo-fence cx="150" cy="120" r="80" class="geo-circle"/>
<circle data-geo-accuracy cx="150" cy="120" r="5" class="geo-accuracy"/>
<path d="M144 120h12M150 114v12" class="geo-center"/>
<circle data-geo-device cx="150" cy="120" r="3" class="geo-device"/>
<text x="150" y="16" text-anchor="middle">N ↑</text>
</svg>
<p class="geo-legend">＋ Punto autorizado · ● Dispositivo · Círculo sólido: radio · Círculo punteado: precisión</p>
<p data-geo-metrics role="status">Consulta puntual; no hay seguimiento continuo.</p>
<button type="button" data-geo-consult class="btn-secondary">Consultar mi ubicación ahora</button>
</details>
