<details class="privacy-generator" open>
    <summary>Generar un borrador provisional de aviso de privacidad</summary>
    <p class="muted">Esta ayuda no garantiza cumplimiento legal. Revisa y adapta el texto antes de guardarlo y publicarlo. También puedes escribir o pegar tu aviso directamente en el editor.</p>
    <button type="button" class="btn-secondary" data-privacy-business data-name="{{ $organization->name }}" data-address="{{ $organization->address }}" data-email="{{ $organization->email }}">{{ ($laborPrivacy??false)?'Revisar y usar nombre del empleador':'Revisar y usar datos del negocio' }}</button>
    <div class="grid">
        <label>Nombre o razón social del responsable<input data-privacy-field="responsible" maxlength="255"></label>
        <label>Domicilio<textarea data-privacy-field="address" rows="2" maxlength="1000"></textarea></label>
        <label>Datos personales recopilados<textarea data-privacy-field="data" rows="3" maxlength="3000" placeholder="Indica únicamente los datos que realmente recopilas."></textarea></label>
        <label>Finalidades necesarias<textarea data-privacy-field="necessary" rows="3" maxlength="3000"></textarea></label>
        <label>Finalidades adicionales (opcional)<textarea data-privacy-field="additional" rows="3" maxlength="3000" placeholder="No incorpora una autorización para marketing."></textarea></label>
        <label>Persona o departamento de privacidad<input data-privacy-field="department" maxlength="255"></label>
        <label>Correo de privacidad y solicitudes ARCO<input data-privacy-field="email" inputmode="email" maxlength="255"></label>
        <label>Procedimiento para ejercer derechos ARCO<textarea data-privacy-field="arco" rows="3" maxlength="3000" placeholder="Explica cómo solicitar acceso, rectificación, cancelación u oposición y cómo se atenderá la solicitud."></textarea></label>
        <label>Transferencias de datos<select data-privacy-field="transfers"><option value="">Selecciona</option><option value="no">No se prevén transferencias</option><option value="yes">Sí, describirlas</option></select></label>
        <label>Destinatarios y finalidades de las transferencias (si corresponde)<textarea data-privacy-field="transfer_details" rows="3" maxlength="3000"></textarea></label>
        <label>Medio para informar cambios al aviso<textarea data-privacy-field="changes" rows="2" maxlength="2000"></textarea></label>
    </div>
    <button type="button" data-privacy-generate>Colocar borrador provisional en el editor</button>
    <p class="muted" data-privacy-status role="status" aria-live="polite"></p>
</details>
