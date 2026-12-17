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
    if (!trigger || trigger.closest('[wire\\:id], [role="dialog"], .fixed.inset-0, .rct-overlay, .sjv-overlay, .coa-overlay, .jm-overlay, .fp-modal, .fxd-modal')) return;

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

// Page-transition loader (full navigation/submits only) + inline button spinner on Livewire actions
(function () {
    let loaderEl = null;
    let pendingNav = 0;
    let failsafeTimer = null;

    function ensureLoader() {
        if (loaderEl) return loaderEl;
        if (!document.body) return null;
        loaderEl = document.createElement('span');
        loaderEl.id = 'rmsc-page-loader';
        loaderEl.setAttribute('aria-hidden', 'true');
        loaderEl.textContent = 'Loading...';
        document.body.appendChild(loaderEl);
        return loaderEl;
    }

    function startPageLoader(btn) {
        const el = ensureLoader();
        pendingNav++;
        clearTimeout(failsafeTimer);
        failsafeTimer = setTimeout(function () { stopPageLoader(true); }, 15000);
        if (el) el.classList.add('is-active');
        if (isActionButton(btn)) btn.classList.add('rmsc-btn-loading');
    }

    function stopPageLoader(force) {
        pendingNav = force ? 0 : Math.max(0, pendingNav - 1);
        if (pendingNav > 0) return;
        clearTimeout(failsafeTimer);
        if (loaderEl) loaderEl.classList.remove('is-active');
    }

    function isActionButton(btn) {
        if (!(btn instanceof Element)) return false;
        if (btn.hasAttribute('data-no-loader') || btn.querySelector('[wire\\:loading]')) return false;
        if ((btn.textContent || '').trim().length === 0) return false;
        if (btn.closest('thead')) return false;
        if (btn.getAttribute('type') === 'submit') return true;
        const clickExpr = (btn.getAttribute('wire:click') || '').trim();
        if (!clickExpr) return false;
        return !/^(close|\$set|set[A-Z]|toggleSort|previousPage|nextPage|gotoPage)/.test(clickExpr);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ensureLoader);
    } else {
        ensureLoader();
    }

    // Track last triggered submit/action button so only that button shows an inline spinner during its Livewire commit
    let lastTriggerBtn = null;
    document.addEventListener('click', function (e) {
        const target = e.target;
        if (!(target instanceof Element)) return;

        const btn = target.closest('button[wire\\:click], button[type="submit"], button[wire\\:target]');
        if (isActionButton(btn)) {
            lastTriggerBtn = btn;
            setTimeout(function () {
                if (lastTriggerBtn === btn) lastTriggerBtn = null;
            }, 600);
        }

        const link = target.closest('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.hasAttribute('download') || link.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
            return;
        }
        try {
            const url = new URL(href, window.location.origin);
            if (url.origin === window.location.origin && url.href !== window.location.href) {
                startPageLoader(null);
            }
        } catch (err) {}
    }, true);

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.hasAttribute('wire:submit') || form.hasAttribute('wire:submit.prevent')) return;
        if (form.target === '_blank') return;
        startPageLoader(e.submitter || null);
    });

    window.addEventListener('pageshow', function () {
        stopPageLoader(true);
    });
    document.addEventListener('livewire:navigating', function () {
        startPageLoader(null);
    });
    document.addEventListener('livewire:navigated', function () {
        stopPageLoader(true);
    });
    document.addEventListener('livewire:init', function () {
        if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;
        // Livewire commits never block the screen with #rmsc-page-loader; only a clicked action button gets an inline spinner
        window.Livewire.hook('commit', function ({ succeed, fail }) {
            const trigger = lastTriggerBtn;
            lastTriggerBtn = null;
            if (trigger && trigger.isConnected) {
                trigger.classList.add('rmsc-btn-loading');
            }
            const clearBtn = function () {
                if (trigger) trigger.classList.remove('rmsc-btn-loading');
            };
            succeed(clearBtn);
            fail(clearBtn);
        });
    });
})();
