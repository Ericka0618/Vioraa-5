const search = document.querySelector('#ayuda-buscar');
const normalize = (value) => value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('es');
search?.addEventListener('input', () => {
    const terms = normalize(search.value).trim().split(/\s+/);
    let visible = 0;
    for (const section of document.querySelectorAll('[data-ayuda-capitulo]')) {
        const content = normalize(section.textContent);
        section.hidden = !terms.every((term) => content.includes(term));
        document.querySelector(`[data-ayuda-indice="${section.id}"]`).hidden = section.hidden;
        if (!section.hidden) visible++;
    }
    document.querySelector('#ayuda-resultados').textContent = search.value.trim()
        ? `${visible} capítulos encontrados` : '';
});
document.querySelector('#ayuda-pantalla')?.addEventListener('click', async () => {
    const frame = document.querySelector('#ayuda-pdf');
    try {
        await frame.requestFullscreen();
    } catch {
        window.location.assign(frame.src);
    }
});
document.querySelector('#ayuda-imprimir')?.addEventListener('click', () => window.print());
