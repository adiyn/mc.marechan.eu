document.querySelectorAll('[data-copy-ip]').forEach((btn) => {
    const original = btn.textContent;
    btn.addEventListener('click', async () => {
        const ip = btn.dataset.copyIp;
        try {
            await navigator.clipboard.writeText(ip);
            btn.textContent = btn.dataset.copied || 'copied!';
            setTimeout(() => { btn.textContent = original; }, 1600);
        } catch {
            prompt(btn.dataset.prompt || 'Copy server address:', ip);
        }
    });
});
