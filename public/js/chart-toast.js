(() => {
    const status = document.getElementById('ttl-status');
    if (!status) return;
    const descriptor = Object.getOwnPropertyDescriptor(Node.prototype, 'textContent');
    let remaining = 5000, started = 0, timer = null, pointer = null;
    const close = () => { timer = null; descriptor.set.call(status, ''); };
    const near = () => {
        if (!pointer || !descriptor.get.call(status)) return false;
        const rect = status.getBoundingClientRect();
        return pointer.x >= rect.left - rect.width * .25 && pointer.x <= rect.right + rect.width * .25
            && pointer.y >= rect.top - rect.height * .25 && pointer.y <= rect.bottom + rect.height * .25;
    };
    const resume = () => { if (!timer && descriptor.get.call(status) && !near()) { started = Date.now(); timer = setTimeout(close, remaining); } };
    document.addEventListener('pointermove', event => {
        pointer = {x:event.clientX, y:event.clientY};
        if (near() && timer) { clearTimeout(timer); timer = null; remaining = Math.max(0, remaining - (Date.now() - started)); }
        else if (!near()) resume();
    });
    document.addEventListener('pointerleave', () => { pointer = null; resume(); });
    Object.defineProperty(status, 'textContent', {
        get: () => descriptor.get.call(status),
        set: value => {
            if (!value) return;
            value = String(value);
            if (/[A-Za-z]/.test(value)) value = 'انجام عملیات با خطا روبه‌رو شد؛ دوباره تلاش کنید.';
            if (value === descriptor.get.call(status)) return;
            if (timer) clearTimeout(timer);
            timer = null; remaining = 5000;
            status.dataset.kind = /هشدار|اخطار|وارنینگ|بررسی برخی|نزدیک است/.test(value) ? 'warning' : /خطا|ناموفق|نشد|ممکن نیست|برقرار نشد/.test(value) ? 'error' : 'info';
            descriptor.set.call(status, value);
            resume();
        },
    });
})();
