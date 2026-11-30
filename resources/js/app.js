const dashboardCards = document.querySelectorAll('.dashboard-card');
const dashboardCounters = document.querySelectorAll('[data-dashboard-counter]');
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

if (dashboardCards.length > 0 && !prefersReducedMotion) {
    import('gsap').then(({ gsap }) => {
        dashboardCounters.forEach((counter, index) => {
            const target = Number(counter.dataset.dashboardCounter);

            if (!Number.isFinite(target)) {
                throw new Error('Dashboard counter target must be a finite number.');
            }

            if (target === 0) {
                return;
            }

            const decimals = Number(counter.dataset.dashboardCounterDecimals);
            const formatter = new Intl.NumberFormat('en-PH', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            });
            const prefix = counter.dataset.dashboardCounterPrefix ?? '';
            const suffix = counter.dataset.dashboardCounterSuffix ?? '';
            const value = { current: 0 };

            counter.textContent = `${prefix}${formatter.format(value.current)}${suffix}`;
            gsap.to(value, {
                current: target,
                duration: 0.45,
                delay: Math.min(index * 0.04, 0.2),
                ease: 'power2.out',
                onUpdate: () => {
                    counter.textContent = `${prefix}${formatter.format(value.current)}${suffix}`;
                },
            });
        });

        gsap.fromTo(
            dashboardCards,
            { opacity: 0, y: 18, scale: 0.985 },
            {
                opacity: 1,
                y: 0,
                scale: 1,
                duration: 0.52,
                ease: 'expo.out',
                stagger: 0.04,
                clearProps: 'transform,opacity',
            },
        );
    });
}

document.addEventListener('click', (event) => {
    const editButton = event.target.closest('[data-confirm-edit]');

    if (!editButton) {
        return;
    }

    const message = editButton.dataset.confirmMessage
        || (editButton.dataset.recordName
            ? `Are you sure you want to edit "${editButton.dataset.recordName}"?`
            : 'Are you sure you want to edit this record?');

    if (!window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm-delete]');

    if (!form) {
        return;
    }

    const message = form.dataset.confirmMessage
        || (form.dataset.recordName
            ? `Are you sure you want to delete "${form.dataset.recordName}"? This action cannot be undone.`
            : 'Are you sure you want to delete this record? This action cannot be undone.');

    if (!window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
