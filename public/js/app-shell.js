(function () {
    const OVERLAY_SEL = '.fixed.inset-0:not(.lg\\:hidden):not([role="status"]):not([role="alert"]), .jm-overlay, .coa-overlay, .fp-modal, .fxd-modal';

    function isModalBackdropTarget(target) {
        if (!(target instanceof Element)) return false;
        if (target.closest('button, a, input, select, textarea, label, [role="button"], form, table, .bg-white')) return false;
        if (target.matches(OVERLAY_SEL)) return true;
        const parent = target.parentElement;
        return !!(parent && parent.matches(OVERLAY_SEL) && target.matches('.absolute.inset-0, .fixed.inset-0, .min-h-full, .min-h-screen'));
    }

    // Register capture listeners before Alpine/Livewire so backdrop clicks cannot trigger @click.away or backdrop wire:click
    ['pointerdown', 'mousedown', 'touchstart', 'click'].forEach(function (evtName) {
        window.addEventListener(evtName, function (e) {
            if (isModalBackdropTarget(e.target)) {
                e.stopImmediatePropagation();
                e.preventDefault();
            }
        }, true);
    });
})();

// Forward wire:click actions rendered in header slots (outside [wire:id]) to the page Livewire component
document.addEventListener('click', function (e) {
    const trigger = e.target && e.target.closest ? e.target.closest('[wire\\:click]') : null;
    if (!trigger || trigger.closest('[wire\\:id]')) return;

    const expr = (trigger.getAttribute('wire:click') || '').trim();
    if (!expr) return;

    e.preventDefault();
    const root = document.querySelector('main [wire\\:id]');
    const lw = root && window.Livewire && typeof window.Livewire.find === 'function'
        ? window.Livewire.find(root.getAttribute('wire:id'))
        : null;

    if (!lw) {
        window.location.reload();
        return;
    }

    const icon = trigger.querySelector('svg');
    if (icon) icon.classList.add('animate-spin');
    trigger.disabled = true;

    const done = function () {
        if (icon) icon.classList.remove('animate-spin');
        trigger.disabled = false;
    };

    try {
        if (expr === '$refresh') {
            Promise.resolve(lw.$refresh()).finally(done);
            return;
        }
        const match = expr.match(/^([A-Za-z_][A-Za-z0-9_]*)\s*(?:\(\s*\))?$/);
        if (match && typeof lw.call === 'function') {
            Promise.resolve(lw.call(match[1])).finally(done);
            return;
        }
    } catch (err) {
        done();
    }
    window.location.reload();
});
