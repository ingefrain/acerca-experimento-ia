(() => {
    const search = document.getElementById('plans-search');
    const state = document.getElementById('plans-state');
    if (!search || !state) return;
    const cards = [...document.querySelectorAll('[data-plan-search]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
    const filter = () => {
        const query = normalize(search.value.trim());
        let visible = 0;
        cards.forEach(card => {
            card.hidden = !normalize(card.dataset.planSearch).includes(query)
                || (state.value !== '' && state.value !== card.dataset.planState);
            if (!card.hidden) visible++;
        });
        document.getElementById('plans-empty').hidden = visible !== 0;
    };
    search.addEventListener('input', filter);
    state.addEventListener('change', filter);
})();
