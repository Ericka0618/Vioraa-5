(() => {
    const panel = document.querySelector('[data-verificacion]');
    if (!panel) return;

    const expiry = panel.querySelector('[data-expiracion]');
    const resend = panel.querySelector('[data-reenviar]');
    const wait = panel.querySelector('[data-espera-texto]');
    const verify = panel.querySelector('button[value="verificar"]');
    const validFor = Number(panel.dataset.vigencia);
    const cooldown = Number(panel.dataset.espera);
    const started = performance.now();

    function update() {
        const elapsed = Math.floor((performance.now() - started) / 1000);
        const remaining = Math.max(0, validFor - elapsed);
        const delay = Math.max(0, cooldown - elapsed);
        if (validFor > 0) {
            const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
            const seconds = String(remaining % 60).padStart(2, '0');
            expiry.textContent = remaining ? `Tiempo restante del código: ${minutes}:${seconds}` : 'El código venció. Solicita uno nuevo.';
        }
        if (verify) verify.disabled = remaining === 0;
        resend.disabled = delay > 0;
        wait.textContent = delay ? `Disponible en ${delay} s` : '';
        if (remaining || delay) window.setTimeout(update, 250);
    }

    update();
})();
