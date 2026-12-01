(() => {
    document.querySelectorAll('[data-commercial-plan-select]').forEach(container => {
        const select = container.querySelector('select');
        const summary = container.querySelector('[data-plan-summary]');
        const inclusions = container.querySelector('[data-plan-inclusions]');
        const featureList = container.querySelector('[data-plan-feature-list]');
        const restorePlanOptions = () => [...select.options].forEach(option => {
            if (!option.value || option.dataset.planOptionLabel === undefined) return;
            if (option.hidden) option.hidden = false;
            if (option.textContent !== option.dataset.planOptionLabel) option.textContent = option.dataset.planOptionLabel;
        });
        const addFeature = feature => {
            const item = document.createElement('li');
            if (!feature || typeof feature.name !== 'string') {
                item.className = 'commercial-plan-empty';
                item.textContent = 'Sin servicios configurados.';
                featureList.append(item);
                return;
            }

            const check = document.createElement('span');
            check.className = 'commercial-plan-check';
            check.setAttribute('aria-hidden', 'true');
            check.textContent = '✓';

            const copy = document.createElement('span');
            copy.className = 'commercial-plan-feature-copy';
            const name = document.createElement('strong');
            name.textContent = feature.name;
            copy.append(name);

            if (Array.isArray(feature.details) && feature.details.length) {
                const details = document.createElement('span');
                details.className = 'commercial-plan-feature-details';
                details.textContent = feature.details.join(' · ');
                copy.append(details);
            }

            item.append(check, copy);
            featureList.append(item);
        };
        const update = () => {
            restorePlanOptions();
            const option = select.selectedOptions[0];
            if (!select.value) {
                inclusions.hidden = true;
                featureList.replaceChildren();
                summary.textContent = '';
                summary.hidden = true;
                return;
            }

            let features = [];
            try { features = JSON.parse(option.dataset.planFeatures || '[]'); } catch {}
            featureList.replaceChildren();
            if (Array.isArray(features) && features.length) features.forEach(addFeature);
            else addFeature(null);
            inclusions.hidden = false;
            summary.textContent = option.dataset.planSummary || option.textContent.trim();
            summary.hidden = false;
        };
        new MutationObserver(restorePlanOptions).observe(select, {
            subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden'],
        });
        select.addEventListener('change', update);
        select.form?.addEventListener('reset', () => setTimeout(update, 0));
        update();
    });
})();
