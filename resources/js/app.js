const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const themeToggle = document.getElementById('theme-toggle');

if (themeToggle) {
    const themeLabel = document.getElementById('theme-toggle-label');
    const moonIcon = themeToggle.querySelector('[data-theme-icon="moon"]');
    const sunIcon = themeToggle.querySelector('[data-theme-icon="sun"]');

    function syncThemeToggle() {
        const isDark = document.documentElement.classList.contains('dark');

        themeToggle.setAttribute('aria-pressed', String(isDark));
        themeToggle.setAttribute('aria-label', `Switch to ${isDark ? 'light' : 'dark'} mode`);
        themeLabel.textContent = isDark ? 'Light mode' : 'Dark mode';
        moonIcon.classList.toggle('hidden', isDark);
        sunIcon.classList.toggle('hidden', !isDark);
    }

    function applyTheme(isDark) {
        document.documentElement.classList.toggle('dark', isDark);
        localStorage.setItem('theme', isDark ? 'dark' : 'light');
        syncThemeToggle();
        document.dispatchEvent(new CustomEvent('app:theme-changed', {
            detail: {theme: isDark ? 'dark' : 'light'},
        }));
    }

    themeToggle.addEventListener('click', () => {
        const isDark = !document.documentElement.classList.contains('dark');

        if (prefersReducedMotion
            || document.visibilityState !== 'visible'
            || typeof document.startViewTransition !== 'function') {
            applyTheme(isDark);

            return;
        }

        const transition = document.startViewTransition(() => applyTheme(isDark));

        transition.ready.then(() => {
            const radius = Math.hypot(window.innerWidth, window.innerHeight);

            document.documentElement.animate(
                {
                    clipPath: [
                        'circle(0px at 0px 0px)',
                        `circle(${radius}px at 0px 0px)`,
                    ],
                },
                {
                    duration: 550,
                    easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                    pseudoElement: '::view-transition-new(root)',
                },
            );
        }).catch((error) => {
            if (error.name !== 'AbortError' && error.name !== 'InvalidStateError') {
                console.error('Theme view transition failed.', error);
            }
        });
    });

    document.addEventListener('turbo:load', syncThemeToggle);
    document.addEventListener('livewire:navigated', syncThemeToggle);

    syncThemeToggle();
}

let sidebarNav = document.querySelector('#sidebar nav');
let sidebarPill = sidebarNav?.querySelector('.sidebar-active-pill');
let sidebarRoot = document.getElementById('sidebar');
let mainContent = document.querySelector('main.app-page-content');
let activeSidebarLink = sidebarNav?.querySelector('a[aria-current="page"]');

if (sidebarNav && sidebarPill && activeSidebarLink && sidebarRoot && mainContent) {
    const originKeys = {
        top: 'sidebar-active-pill-origin-top',
        height: 'sidebar-active-pill-origin-height',
        left: 'sidebar-active-pill-origin-left',
        width: 'sidebar-active-pill-origin-width',
        targetPath: 'sidebar-active-pill-origin-path',
        sourcePath: 'sidebar-active-pill-origin-link',
    };
    const originTopKey = originKeys.top;
    const originHeightKey = originKeys.height;
    const originLeftKey = originKeys.left;
    const originWidthKey = originKeys.width;
    const originPathKey = originKeys.targetPath;
    const originLinkKey = originKeys.sourcePath;
    const storedTop = Number(sessionStorage.getItem(originTopKey));
    const storedHeight = Number(sessionStorage.getItem(originHeightKey));
    const storedLeft = Number(sessionStorage.getItem(originLeftKey));
    const storedWidth = Number(sessionStorage.getItem(originWidthKey));
    const storedPath = sessionStorage.getItem(originPathKey);
    const storedOriginLinkPath = sessionStorage.getItem(originLinkKey);
    const hasValidOrigin = storedPath === window.location.pathname
        && Number.isFinite(storedTop)
        && storedTop >= 0
        && Number.isFinite(storedHeight)
        && storedHeight > 0
        && Number.isFinite(storedLeft)
        && storedLeft >= 0
        && Number.isFinite(storedWidth)
        && storedWidth > 0;

    function clearStoredOrigin() {
        Object.values(originKeys).forEach((key) => sessionStorage.removeItem(key));
    }

    clearStoredOrigin();

    let pillTarget = activeSidebarLink;
    let stretchTimer;
    let currentController = null;
    let latestNavId = 0;
    let pillTargetNavId = 0;
    let skeletonVisibleAt = null;

    function setCurrentPillLink(link) {
        const nav = link?.closest('nav') ?? document.querySelector('#sidebar nav');

        nav?.querySelectorAll('.sidebar-pill-current').forEach((currentLink) => {
            currentLink.classList.remove('sidebar-pill-current');
        });

        link?.classList.add('sidebar-pill-current');
    }

    function setPillPosition(left, top, width, height, animate = true) {
        sidebarPill.classList.remove('is-stretched');
        sidebarPill.style.left = `${left}px`;
        sidebarPill.style.width = `${width}px`;
        sidebarPill.style.setProperty('--sidebar-pill-y', `${top}px`);
        sidebarPill.style.setProperty('--sidebar-pill-height', `${height}px`);
        sidebarPill.classList.add('is-ready');

        if (!animate || prefersReducedMotion) {
            window.clearTimeout(stretchTimer);
            sidebarPill.style.transition = 'none';
            void sidebarPill.offsetHeight;
            sidebarPill.style.removeProperty('transition');

            return;
        }

        sidebarPill.classList.add('is-stretched');
        window.clearTimeout(stretchTimer);
        stretchTimer = window.setTimeout(() => {
            sidebarPill.classList.remove('is-stretched');
        }, 110);
    }

    function finishPillTransition(event) {
        if (event.target === sidebarPill
            && event.propertyName === 'transform'
            && pillTargetNavId === latestNavId) {
            window.clearTimeout(stretchTimer);
            sidebarPill.classList.remove('is-stretched');
            setCurrentPillLink(pillTarget);
        }
    }

    sidebarPill.addEventListener('transitionend', finishPillTransition);

    function movePillToLink(link, animate = true) {
        if (!link) {
            return;
        }

        const nextPill = link.closest('nav')?.querySelector('.sidebar-active-pill');
        if (!nextPill) {
            return;
        }

        if (nextPill !== sidebarPill) {
            sidebarPill?.removeEventListener('transitionend', finishPillTransition);
            sidebarPill = nextPill;
            sidebarPill.addEventListener('transitionend', finishPillTransition);
        }

        pillTarget = link;
        pillTargetNavId = latestNavId;
        setCurrentPillLink(animate && !prefersReducedMotion ? null : link);
        setPillPosition(link.offsetLeft, link.offsetTop, link.offsetWidth, link.offsetHeight, animate);
    }

    function savePillOrigin(sourceLink, targetUrl) {
        sessionStorage.setItem(originTopKey, String(sourceLink.offsetTop));
        sessionStorage.setItem(originHeightKey, String(sourceLink.offsetHeight));
        sessionStorage.setItem(originLeftKey, String(sourceLink.offsetLeft));
        sessionStorage.setItem(originWidthKey, String(sourceLink.offsetWidth));
        sessionStorage.setItem(originPathKey, targetUrl.pathname);
        sessionStorage.setItem(originLinkKey, sourceLink.pathname);
    }

    function setActiveSidebarLink(link) {
        link.closest('nav')?.querySelectorAll('a[aria-current="page"], a.active').forEach((currentLink) => {
            currentLink.removeAttribute('aria-current');
            currentLink.classList.remove('active');
        });

        link.setAttribute('aria-current', 'page');
        link.classList.add('active');
        activeSidebarLink = link;
    }

    function syncSidebarToPath(pathname = window.location.pathname, animate = false) {
        const nav = document.querySelector('#sidebar nav');
        const link = Array.from(nav?.querySelectorAll('a[data-skeleton]') ?? [])
            .find((candidate) => new URL(candidate.href, window.location.origin).pathname === pathname);

        if (!link) {
            return null;
        }

        sidebarNav = nav;
        sidebarRoot = document.getElementById('sidebar');
        mainContent = document.querySelector('main.app-page-content');
        setActiveSidebarLink(link);
        movePillToLink(link, animate);

        return link;
    }

    function delay(milliseconds) {
        return new Promise((resolve) => window.setTimeout(resolve, milliseconds));
    }

    function unloadPageScripts() {
        document.dispatchEvent(new CustomEvent('app:page-unloading'));
    }

    function showSidebarSkeleton(skeletonTemplate) {
        skeletonVisibleAt = performance.now();
        mainContent.classList.remove('is-page-entering');
        unloadPageScripts();
        mainContent.replaceChildren(skeletonTemplate.content.cloneNode(true));
        mainContent.setAttribute('aria-busy', 'true');
    }

    async function executePageScripts(container, myNavId) {
        const scripts = Array.from(container.querySelectorAll('script'));

        for (const inertScript of scripts) {
            if (myNavId !== latestNavId) {
                return;
            }

            const executableScript = document.createElement('script');
            Array.from(inertScript.attributes).forEach((attribute) => {
                executableScript.setAttribute(attribute.name, attribute.value);
            });

            if (executableScript.src) {
                await new Promise((resolve, reject) => {
                    executableScript.addEventListener('load', resolve, {once: true});
                    executableScript.addEventListener('error', () => {
                        reject(new Error(`Unable to load page script: ${executableScript.src}`));
                    }, {once: true});
                    inertScript.replaceWith(executableScript);
                });
            } else {
                executableScript.textContent = `(() => {\n${inertScript.textContent}\n})();`;
                inertScript.replaceWith(executableScript);
            }
        }
    }

    async function navigateSidebar(anchor, navLink, targetUrl = new URL(anchor.href), updateHistory = true) {
        const myNavId = ++latestNavId;
        currentController?.abort();

        const navigationController = new AbortController();
        currentController = navigationController;
        const previousLink = activeSidebarLink;
        const skeletonTemplate = document.getElementById(`sidebar-skeleton-${anchor.dataset.skeleton}`);

        if (!skeletonTemplate) {
            console.error(`Missing sidebar skeleton template: ${anchor.dataset.skeleton}`);
            window.location.assign(targetUrl.href);

            return;
        }

        if (updateHistory) {
            savePillOrigin(previousLink, targetUrl);
        }
        setActiveSidebarLink(navLink);
        movePillToLink(navLink);

        if (window.matchMedia('(max-width: 767px)').matches) {
            sidebarRoot.classList.add('-translate-x-full');
            document.getElementById('sidebar-overlay')?.classList.add('hidden');
            document.getElementById('sidebar-toggle')?.setAttribute('aria-expanded', 'false');
        }

        const responsePromise = fetch(targetUrl.href, {
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: navigationController.signal,
        }).then(async (response) => ({
            response,
            markup: await response.text(),
        }));

        let skeletonShown = false;

        try {
            let graceTimer;
            const firstResult = await Promise.race([
                responsePromise.then((result) => ({type: 'response', result})),
                new Promise((resolve) => {
                    graceTimer = window.setTimeout(() => resolve({type: 'grace'}), 150);
                }),
            ]);
            window.clearTimeout(graceTimer);

            let result;
            if (firstResult.type === 'grace') {
                if (myNavId !== latestNavId) {
                    return;
                }

                showSidebarSkeleton(skeletonTemplate);
                skeletonShown = true;
                [result] = await Promise.all([responsePromise, delay(500)]);
            } else {
                result = firstResult.result;
            }

            if (myNavId !== latestNavId) {
                return;
            }

            if (skeletonVisibleAt !== null) {
                const remainingSkeletonTime = 500 - (performance.now() - skeletonVisibleAt);
                if (!skeletonShown && remainingSkeletonTime > 0) {
                    await delay(remainingSkeletonTime);
                }

                if (myNavId !== latestNavId) {
                    return;
                }

                skeletonVisibleAt = null;
            }

            if (!result.response.ok || result.response.redirected) {
                throw new Error(`Sidebar navigation returned ${result.response.status} for ${targetUrl.href}`);
            }

            const nextDocument = new DOMParser().parseFromString(result.markup, 'text/html');
            const nextMain = nextDocument.querySelector('main');

            if (!nextMain) {
                clearStoredOrigin();
                window.location.assign(targetUrl.href);

                return;
            }

            if (updateHistory) {
                window.history.pushState({sidebarNavigation: true}, '', targetUrl.href);
            }

            document.title = nextDocument.title;
            const nextBreadcrumb = nextDocument.querySelector('[data-app-breadcrumb]');
            const breadcrumb = document.querySelector('[data-app-breadcrumb]');
            if (nextBreadcrumb && breadcrumb) {
                breadcrumb.textContent = nextBreadcrumb.textContent;
            }

            const nextContent = Array.from(nextMain.childNodes)
                .map((node) => document.importNode(node, true));

            if (!skeletonShown) {
                unloadPageScripts();
            }

            if (skeletonShown) {
                mainContent.classList.add('is-page-entering');
            }
            mainContent.replaceChildren(...nextContent);
            mainContent.removeAttribute('aria-busy');
            clearStoredOrigin();

            if (updateHistory) {
                window.scrollTo(0, 0);
            }

            if (skeletonShown) {
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        if (myNavId === latestNavId) {
                            mainContent.classList.remove('is-page-entering');
                        }
                    });
                });
            }

            await executePageScripts(mainContent, myNavId);
            if (myNavId === latestNavId) {
                syncSidebarToPath(window.location.pathname, false);
                document.dispatchEvent(new CustomEvent('app:page-loaded'));
            }
        } catch (error) {
            if (error.name === 'AbortError' || myNavId !== latestNavId) {
                return;
            }

            console.error('Sidebar navigation failed; loading the requested page normally.', error);
            window.location.assign(targetUrl.href);
        } finally {
            if (myNavId === latestNavId && currentController === navigationController) {
                currentController = null;
            }
        }
    }

    syncSidebarToPath(window.location.pathname, false);

    if (hasValidOrigin && !prefersReducedMotion) {
        const originLink = Array.from(sidebarNav.querySelectorAll('a[href]'))
            .find((link) => link.pathname === storedOriginLinkPath && link !== activeSidebarLink);

        setCurrentPillLink(originLink);
        setPillPosition(storedLeft, storedTop, storedWidth, storedHeight, false);
        requestAnimationFrame(() => movePillToLink(activeSidebarLink));
    } else {
        movePillToLink(activeSidebarLink, false);
    }

    document.addEventListener('focusin', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (link && sidebarNav.contains(link)) {
            movePillToLink(link);
        }
    });

    document.addEventListener('focusout', (event) => {
        if (event.target instanceof Element
            && event.target.closest('#sidebar nav')
            && !sidebarNav.contains(event.relatedTarget)) {
            requestAnimationFrame(() => movePillToLink(activeSidebarLink));
        }
    });

    window.addEventListener('resize', () => {
        movePillToLink(pillTarget, false);
    });

    document.addEventListener('click', (event) => {
        const anchor = event.target instanceof Element ? event.target.closest('a[data-skeleton]') : null;
        const currentSidebarRoot = document.getElementById('sidebar');

        if (!anchor || !currentSidebarRoot?.contains(anchor) || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
            || anchor.target === '_blank' || anchor.hasAttribute('download')) {
            return;
        }

        const targetUrl = new URL(anchor.href);
        if (targetUrl.origin !== window.location.origin) {
            return;
        }

        const navLink = Array.from(sidebarNav.querySelectorAll('a[data-skeleton]'))
            .find((link) => link.dataset.skeleton === anchor.dataset.skeleton);

        if (!navLink) {
            return;
        }

        if (targetUrl.href === window.location.href && !currentController) {
            event.preventDefault();
            latestNavId++;
            syncSidebarToPath(window.location.pathname, false);

            return;
        }

        event.preventDefault();
        void navigateSidebar(anchor, navLink, targetUrl, targetUrl.href !== window.location.href);
    });

    window.addEventListener('popstate', () => {
        const targetUrl = new URL(window.location.href);
        const navLink = syncSidebarToPath(targetUrl.pathname, true);

        if (!navLink) {
            latestNavId++;
            currentController?.abort();
            currentController = null;
            window.location.reload();

            return;
        }

        void navigateSidebar(navLink, navLink, targetUrl, false);
    });

    document.addEventListener('turbo:load', () => {
        latestNavId++;
        currentController?.abort();
        currentController = null;
        syncSidebarToPath(window.location.pathname, false);
    });
}

function initializeDashboard() {
    const dashboardCards = document.querySelectorAll('.dashboard-card');
    const dashboardCounters = document.querySelectorAll('[data-dashboard-counter]');

    if (dashboardCards.length === 0 || prefersReducedMotion) {
        return;
    }

    import('gsap').then(({gsap}) => {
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

initializeDashboard();
document.addEventListener('app:page-loaded', initializeDashboard);

const editConfirmationModal = document.getElementById('edit-confirmation-modal');
const editConfirmationMessage = document.getElementById('edit-confirmation-message');
const editConfirmationCancel = document.getElementById('edit-confirmation-cancel');
const editConfirmationConfirm = document.getElementById('edit-confirmation-confirm');
const approvedConfirmationForms = new WeakSet();
let pendingConfirmationForm = null;
let confirmationTrigger = null;

function closeEditConfirmation() {
    editConfirmationModal.classList.add('hidden');
    editConfirmationModal.classList.remove('flex');
    editConfirmationModal.setAttribute('aria-hidden', 'true');
    pendingConfirmationForm = null;
    confirmationTrigger?.focus();
}

function openConfirmation(form, trigger, type) {
    pendingConfirmationForm = form;
    confirmationTrigger = trigger;
    const isArchive = type === 'archive';
    editConfirmationModal.dataset.confirmationType = type;
    document.getElementById('edit-confirmation-title').textContent = isArchive ? 'Confirm archive' : 'Confirm changes';
    editConfirmationMessage.textContent = isArchive
        ? (form.dataset.confirmMessage
            || (form.dataset.recordName
                ? `Are you sure you want to delete "${form.dataset.recordName}"? This action cannot be undone.`
                : 'Are you sure you want to delete this record? This action cannot be undone.'))
        : `Are you sure you want to edit "${form.dataset.recordName}"?`;
    editConfirmationConfirm.textContent = isArchive ? 'Archive' : 'Confirm Edit';
    editConfirmationConfirm.classList.toggle('bg-red-700', isArchive);
    editConfirmationConfirm.classList.toggle('hover:bg-red-800', isArchive);
    editConfirmationConfirm.classList.toggle('text-white', isArchive);
    editConfirmationConfirm.classList.toggle('bg-gold', !isArchive);
    editConfirmationConfirm.classList.toggle('hover:bg-gold/90', !isArchive);
    editConfirmationConfirm.classList.toggle('text-maroon', !isArchive);
    editConfirmationModal.classList.remove('hidden');
    editConfirmationModal.classList.add('flex');
    editConfirmationModal.setAttribute('aria-hidden', 'false');
    editConfirmationCancel.focus();
}

editConfirmationCancel.addEventListener('click', closeEditConfirmation);
editConfirmationModal.addEventListener('click', (event) => {
    if (event.target === editConfirmationModal) {
        closeEditConfirmation();
    }
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !editConfirmationModal.classList.contains('hidden')) {
        closeEditConfirmation();
    }
});
editConfirmationConfirm.addEventListener('click', () => {
    if (!pendingConfirmationForm) {
        return;
    }

    const form = pendingConfirmationForm;
    approvedConfirmationForms.add(form);
    closeEditConfirmation();
    form.requestSubmit();
});

document.addEventListener('submit', (event) => {
    const editForm = event.target.closest('form[data-confirm-edit-save]');

    if (approvedConfirmationForms.has(event.target)) {
        approvedConfirmationForms.delete(event.target);
        return;
    }

    if (editForm?.dataset.recordName) {
        event.preventDefault();
        event.stopImmediatePropagation();
        openConfirmation(editForm, event.submitter, 'edit');
        return;
    }

    const form = event.target.closest('form[data-confirm-delete]');

    if (!form) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    openConfirmation(form, event.submitter, 'archive');
}, true);
