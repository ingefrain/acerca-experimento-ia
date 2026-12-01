(() => {
    const prefix = '[ACERCA:formato-ligero-v1]\n';
    const inline = (parent, text) => {
        const pattern = /\*\*([^*\n]+)\*\*|__([^_\n]+)__|~~([^~\n]+)~~|\*([^*\n]+)\*/g;
        let offset = 0;
        for (const match of text.matchAll(pattern)) {
            parent.append(document.createTextNode(text.slice(offset, match.index)));
            const index = [1,2,3,4].find(index => match[index]);
            const node = document.createElement({1:'strong',2:'u',3:'s',4:'em'}[index]);
            node.textContent = match[index];
            parent.append(node);
            offset = match.index + match[0].length;
        }
        parent.append(document.createTextNode(text.slice(offset)));
    };
    const renderPreview = (preview, text) => {
        preview.replaceChildren();
        if (text.startsWith(prefix)) text = text.slice(prefix.length);
        const root = document.createElement('div');
        root.className = 'legal-formatted';
        let list = null;
        for (const line of text.replace(/\r\n/g,'\n').split('\n')) {
            const bullet = line.match(/^- (.*)$/);
            const number = line.match(/^([0-9]+)\. (.*)$/);
            const kind = bullet ? 'ul' : number ? 'ol' : null;
            if (kind !== list?.tagName.toLowerCase()) {
                list = kind ? document.createElement(kind) : null;
                if (list) root.append(list);
            }
            const heading = line.match(/^(#{1,3}) (.*)$/);
            const node = document.createElement(kind ? 'li' : heading ? `h${heading[1].length + 2}` : 'div');
            inline(node, bullet ? bullet[1] : number ? number[2] : heading ? heading[2] : line);
            if (!line) node.append(document.createElement('br'));
            (list || root).append(node);
        }
        preview.append(root);
    };
    const dialog = document.querySelector('[data-privacy-confirm]');
    const confirmChange = message => new Promise(resolve => {
        dialog.querySelector('[data-privacy-confirm-message]').textContent = message;
        dialog.returnValue = 'cancel';
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), {once:true});
        dialog.showModal();
    });
    dialog?.querySelectorAll('[data-privacy-confirm-decision]').forEach(button => {
        button.addEventListener('click', () => dialog.close(button.dataset.privacyConfirmDecision));
    });
    const draftSavedDialog = document.querySelector('[data-privacy-draft-saved]');
    if (draftSavedDialog && typeof draftSavedDialog.showModal === 'function') {
        draftSavedDialog.showModal();
        draftSavedDialog.querySelector('[data-privacy-draft-dismiss]')?.addEventListener('click', () => draftSavedDialog.close());
        draftSavedDialog.querySelector('[data-privacy-draft-review]')?.addEventListener('click', () => {
            draftSavedDialog.close();
            const publication = document.querySelector('#privacy-draft-publication');
            publication?.scrollIntoView({behavior: 'smooth', block: 'start'});
            publication?.querySelector('h2')?.focus({preventScroll: true});
        });
    }
    document.querySelectorAll('.legal-edit-form').forEach(form => {
        const content = form.querySelector('textarea[name="content"],textarea[name="text"]');
        const generator = form.querySelector('.privacy-generator');
        const preview = form.querySelector('[data-legal-preview]');
        form.querySelector('[data-legal-preview-button]')?.addEventListener('click', () => {
            renderPreview(preview, content.value);
            preview.hidden = false;
        });
        form.querySelectorAll('[data-legal-format]').forEach(button => {
            // Preserve the textarea selection when a pointer activates the toolbar.
            button.addEventListener('mousedown', event => event.preventDefault());
            button.addEventListener('click', () => {
                let start = content.selectionStart, end = content.selectionEnd;
                let text = content.value;
                const protectedStart = text.startsWith(prefix) ? prefix.length : 0;
                start = Math.max(start, protectedStart); end = Math.max(end, start);
                const format = button.dataset.legalFormat;
                const markers = {bold:'**',italic:'*',strike:'~~',underline:'__'};
                let replacement, selectionStart, selectionEnd;
                if (markers[format]) {
                    const marker = markers[format];
                    replacement = marker + text.slice(start,end) + marker;
                    selectionStart = start + marker.length;
                    selectionEnd = end + marker.length;
                } else {
                    const lineStart = text.lastIndexOf('\n',start - 1) + 1;
                    const last = end > start && text[end - 1] === '\n' ? end - 1 : end;
                    let lineEnd = text.indexOf('\n',last);
                    if (lineEnd < 0) lineEnd = text.length;
                    start = Math.max(lineStart,protectedStart); end = lineEnd;
                    replacement = text.slice(start,end).split('\n').map((line,index) =>
                        (format === 'bullet' ? '- ' : format === 'number' ? `${index + 1}. ` : '# ') + line).join('\n');
                    selectionStart = start; selectionEnd = start + replacement.length;
                }
                const result = text.slice(0,start) + replacement + text.slice(end);
                if (result.length > content.maxLength) return;
                content.value = result;
                content.focus();
                content.setSelectionRange(selectionStart,selectionEnd);
                content.dispatchEvent(new Event('input',{bubbles:true}));
            });
        });
        content?.addEventListener('input', () => {
            if (!preview) return;
            renderPreview(preview, content.value);
            preview.hidden = false;
        });
        const type = form.querySelector('[name="type"]');
        const updateLegalFields = () => form.querySelectorAll('[data-legal-privacy-field]').forEach(label => {
            label.hidden = type.value !== 'privacy_notice';
            label.querySelectorAll('input').forEach(input => input.disabled = label.hidden);
        });
        type?.addEventListener('change', updateLegalFields);
        if (type) updateLegalFields();
        const generatorModal = form.querySelector('[data-privacy-generator-modal]');
        const editor = form.querySelector('[data-privacy-editor]');
        const save = form.querySelector('button[type=submit]');
        const openEditor = () => { if (editor) editor.hidden = false; if (save) save.hidden = false; };
        form.querySelector('[data-privacy-generator-open]')?.addEventListener('click', () => generatorModal.showModal());
        form.querySelector('[data-privacy-generator-close]')?.addEventListener('click', () => generatorModal.close());
        form.querySelector('[data-privacy-write]')?.addEventListener('click', () => { openEditor(); content.focus(); });
        if (form.hasAttribute('data-privacy-business-form')) {
            const configuration = form.querySelector('[data-privacy-configuration]');
            const selectMode = mode => {
                configuration.hidden = !mode;
                form.querySelector('[name="delivery_mode"]').value = mode || 'internal';
                form.querySelectorAll('[data-privacy-mode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.privacyMode === mode)));
                ['internal','external'].forEach(kind => form.querySelectorAll(`[data-privacy-${kind}]`).forEach(section => {
                    section.hidden = kind !== mode;
                    section.querySelectorAll('input,textarea,button').forEach(input => input.disabled = section.hidden);
                }));
                if (editor) editor.hidden = mode !== 'internal' || !form.dataset.initialMode;
                if (save) save.hidden = mode === 'internal' && editor.hidden;
                content.required = mode === 'internal';
                form.querySelector('[name="external_url"]').required = mode === 'external';
            };
            form.querySelectorAll('[data-privacy-mode]').forEach(button => button.addEventListener('click', () => selectMode(button.dataset.privacyMode)));
            selectMode(form.dataset.initialMode);
        }
        if (!generator) return;
        const field = key => generator.querySelector(`[data-privacy-field="${key}"]`);
        const value = key => field(key).value.trim();
        const status = generator.querySelector('[data-privacy-status]');
        const updateVisibility = () => { generator.hidden = !!type && type.value !== 'privacy_notice'; };
        type?.addEventListener('change', updateVisibility);
        updateVisibility();
        generator.querySelector('[data-privacy-business]').addEventListener('click', async event => {
            const proposed = event.currentTarget.dataset;
            if (!await confirmChange(`¿Incorporar estos datos? Revisa que correspondan al responsable de privacidad.\nNombre: ${proposed.name}\nDomicilio: ${proposed.address || 'Sin configurar'}\nCorreo: ${proposed.email || 'Sin configurar'}\nSe reemplazarán esos campos del generador.`)) return;
            field('responsible').value = proposed.name;
            field('address').value = proposed.address;
            field('email').value = proposed.email;
            status.textContent = 'Datos incorporados para tu revisión. Completa los campos restantes.';
        });
        generator.querySelector('[data-privacy-generate]').addEventListener('click', async () => {
            for (const key of ['responsible', 'address', 'data', 'necessary', 'department', 'email', 'arco', 'transfers', 'changes']) {
                if (!value(key) || (key === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value(key)))) {
                    status.textContent = 'Completa los datos del generador y proporciona un correo válido.';
                    field(key).focus();
                    return;
                }
            }
            if (value('transfers') === 'yes' && !value('transfer_details')) {
                status.textContent = 'Describe los destinatarios y las finalidades de las transferencias.';
                field('transfer_details').focus();
                return;
            }
            if (content.value.trim() && !await confirmChange('¿Reemplazar el texto del editor con el borrador provisional? El documento guardado no se modifica hasta que guardes los cambios.')) return;
            const additional = value('additional')
                ? `${value('additional')}\nEstas finalidades no condicionan la atención de tu solicitud. Su inclusión en este aviso no concede una autorización adicional. Contacta al área de privacidad para limitar su uso o manifestar tu oposición; revisa los mecanismos de consentimiento que correspondan.`
                : 'No se contemplan finalidades adicionales de publicidad o marketing.';
            const transfers = value('transfers') === 'yes' ? value('transfer_details') : 'No se prevén transferencias de datos personales. Revisa que esta declaración corresponda al tratamiento real del negocio.';
            content.value = `AVISO DE PRIVACIDAD\n\nResponsable y domicilio\n${value('responsible')}\n${value('address')}\n\nDatos personales recopilados\n${value('data')}\n\nFinalidades necesarias\n${value('necessary')}\n\nFinalidades adicionales\n${additional}\n\nPrivacidad y derechos ARCO\nÁrea o persona encargada: ${value('department')}\nContacto: ${value('email')}\n${value('arco')}\nPuedes dirigirte a este contacto para limitar el uso o divulgación de tus datos y solicitar la revocación del consentimiento que corresponda. Revisa y completa el procedimiento aplicable.\n\nTransferencias\n${transfers}\n\nCambios al aviso\n${value('changes')}`;
            if(form.querySelector('[name="responsible_name"]'))form.querySelector('[name="responsible_name"]').value = value('responsible');
            if(form.querySelector('[name="privacy_email"]'))form.querySelector('[name="privacy_email"]').value = value('email');
            if (!form.querySelector('[name="title"]').value.trim()) form.querySelector('[name="title"]').value = 'Aviso de privacidad';
            if(form.hasAttribute('data-labor-privacy'))content.value = `# BORRADOR PROVISIONAL · AVISO DE PRIVACIDAD LABORAL

Responsable del tratamiento y domicilio
${value('responsible')}
${value('address')}

Datos de trabajadores que se recopilan
${value('data')}

Finalidades laborales necesarias
${value('necessary')}

Finalidades adicionales declaradas
${value('additional') || 'No declaradas. Revisar antes de publicar.'}

Área de privacidad y procedimiento de derechos
${value('department')} · ${value('email')}
${value('arco')}

Transferencias declaradas
${value('transfers')==='yes'?value('transfer_details'):'El responsable declara que no prevé transferencias; debe verificarlo.'}

Medio para comunicar cambios
${value('changes')}

Texto provisional pendiente de revisión por el responsable. No certifica cumplimiento jurídico; recibir este aviso no implica conformidad con jornadas ni autoriza usos distintos de los declarados.`;
            content.dispatchEvent(new Event('input', {bubbles:true}));
            status.textContent = 'Borrador provisional colocado en el editor. Revísalo y edítalo antes de guardar. No se ha publicado ni guardado automáticamente.';
            generatorModal?.close();
            openEditor();
            content.focus();
        });
    });
})();
