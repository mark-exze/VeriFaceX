import './presence-reconciliation.js';

const enableButton = document.getElementById('enableCameras');
const restartButton = document.getElementById('restartCameras');
const refreshButton = document.getElementById('refreshCameras');
const notice = document.getElementById('cameraStationNotice');
const stationPage = document.querySelector('[data-camera-station-page]');

const PERSISTENT_STATE_KEY = 'verifacexPersistentInstructorShell';
const PERSISTENT_SESSION_KEY = 'verifacex.instructor.persistentMonitoring';
const FULL_NAVIGATION_PATHS = [
    '/instructor/live-monitoring',
    '/instructor/monitoring-station',
    '/instructor/facial-verification',
    '/instructor/occupancy-monitor',
];

const isModifiedClick = (event) => event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

const isPersistentNavigationUrl = (url) => {
    if (url.origin !== window.location.origin || !url.pathname.startsWith('/instructor/')) return false;
    return !FULL_NAVIGATION_PATHS.some((path) => url.pathname.startsWith(path));
};

const initializePersistentInstructorShell = (cameraStation) => {
    const pageContent = cameraStation.closest('.page-content');
    const topbarContext = document.querySelector('.topbar-context');
    const footer = document.querySelector('.footer');
    if (!pageContent || !topbarContext) return;

    const monitoringUrl = new URL(cameraStation.dataset.monitoringUrl || window.location.href, window.location.href).href;
    const monitoringTitle = document.title;
    const monitoringTopbar = topbarContext.innerHTML;
    const stationView = document.createElement('div');
    const workspace = document.createElement('div');
    const dock = document.createElement('aside');
    let activeRequest = null;
    let workspaceUrl = null;

    const persistSession = (currentWorkspace = workspaceUrl) => {
        try {
            sessionStorage.setItem(PERSISTENT_SESSION_KEY, JSON.stringify({
                monitoringUrl,
                workspaceUrl: currentWorkspace,
                updatedAt: Date.now(),
            }));
        } catch (error) {
            // Persistence across a manual refresh is optional when storage is unavailable.
        }
    };

    stationView.id = 'persistentMonitoringView';
    stationView.dataset.persistentMonitoringView = '';
    while (pageContent.firstChild) stationView.appendChild(pageContent.firstChild);

    workspace.id = 'instructorPortalWorkspace';
    workspace.dataset.instructorWorkspace = '';
    workspace.hidden = true;
    pageContent.append(stationView, workspace);

    dock.id = 'persistentMonitoringDock';
    dock.className = 'persistent-monitoring-dock';
    dock.hidden = true;
    dock.innerHTML = `
        <span class="persistent-monitoring-pulse" aria-hidden="true"></span>
        <span class="persistent-monitoring-copy">
            <small>Monitoring active · Room ${cameraStation.dataset.roomName || cameraStation.dataset.roomId || ''}</small>
            <strong id="persistentMonitoringSummary">Waiting for camera activity</strong>
        </span>
        <button type="button" class="btn btn-primary" data-return-to-monitoring>View cameras</button>
    `;
    document.body.appendChild(dock);

    const updateDockSummary = () => {
        const cameraMessage = document.getElementById('cameraAAlertMessage')?.textContent?.trim();
        const occupancyCount = document.getElementById('currentOccupancy')?.textContent?.trim();
        const summary = dock.querySelector('#persistentMonitoringSummary');
        if (!summary) return;
        summary.textContent = occupancyCount && occupancyCount !== '—'
            ? `${cameraMessage || 'Camera A monitoring'} · ${occupancyCount} in room`
            : (cameraMessage || 'Cameras are monitoring');
    };

    const monitoredNodes = [
        document.getElementById('cameraAAlertMessage'),
        document.getElementById('currentOccupancy'),
    ].filter(Boolean);
    const dockObserver = new MutationObserver(updateDockSummary);
    monitoredNodes.forEach((node) => dockObserver.observe(node, { childList: true, characterData: true, subtree: true }));
    updateDockSummary();

    const setActiveNavigation = (parsedDocument, monitoring = false) => {
        document.querySelectorAll('.sidebar .nav-item').forEach((item) => item.classList.remove('active'));
        if (monitoring) {
            document.querySelector('.sidebar [data-monitoring-home-link]')?.classList.add('active');
            return;
        }

        const activeHref = parsedDocument.querySelector('.sidebar .nav-item.active')?.getAttribute('href');
        if (!activeHref) return;
        const activeUrl = new URL(activeHref, window.location.href);
        document.querySelectorAll('.sidebar .nav-item[href]').forEach((item) => {
            const itemUrl = new URL(item.href, window.location.href);
            if (itemUrl.pathname === activeUrl.pathname) item.classList.add('active');
        });
    };

    const clearDynamicPageAssets = () => {
        document.querySelectorAll('[data-persistent-page-asset]').forEach((asset) => asset.remove());
    };

    const installPageStyles = (parsedDocument, responseUrl) => {
        const template = parsedDocument.getElementById('instructorPageStylesTemplate');
        if (!template) return;

        template.content.querySelectorAll('style, link[rel="stylesheet"]').forEach((source) => {
            const asset = source.cloneNode(true);
            asset.dataset.persistentPageAsset = '';
            if (asset.tagName === 'LINK' && asset.hasAttribute('href')) {
                asset.href = new URL(asset.getAttribute('href'), responseUrl).href;
            }
            document.head.appendChild(asset);
        });
    };

    const executeExternalScript = (source, responseUrl) => new Promise((resolve, reject) => {
        const absoluteSource = new URL(source.getAttribute('src'), responseUrl).href;
        const existing = Array.from(document.scripts).find((script) => script.src === absoluteSource);
        if (existing) {
            resolve();
            return;
        }

        const script = document.createElement('script');
        Array.from(source.attributes).forEach((attribute) => {
            if (attribute.name !== 'src') script.setAttribute(attribute.name, attribute.value);
        });
        script.src = absoluteSource;
        script.async = false;
        script.dataset.persistentSharedAsset = '';
        script.addEventListener('load', resolve, { once: true });
        script.addEventListener('error', () => reject(new Error(`Unable to load ${absoluteSource}`)), { once: true });
        document.body.appendChild(script);
    });

    const executeInlineScript = async (source, responseUrl) => {
        const type = (source.getAttribute('type') || 'text/javascript').toLowerCase();
        if (type === 'application/json' || type === 'application/ld+json') return;

        if (type === 'module') {
            const blob = new Blob([`${source.textContent}\n//# sourceURL=${responseUrl}`], { type: 'text/javascript' });
            const blobUrl = URL.createObjectURL(blob);
            try {
                await import(/* @vite-ignore */ blobUrl);
            } finally {
                URL.revokeObjectURL(blobUrl);
            }
            return;
        }

        const run = new Function(`${source.textContent}\n//# sourceURL=${responseUrl}`);
        run.call(window);
    };

    const executePageScripts = async (scripts, responseUrl) => {
        for (const source of scripts) {
            if (source.hasAttribute('src')) await executeExternalScript(source, responseUrl);
            else await executeInlineScript(source, responseUrl);
        }
    };

    const showMonitoring = ({ updateHistory = true } = {}) => {
        activeRequest?.abort();
        workspace.hidden = true;
        stationView.hidden = false;
        dock.hidden = true;
        footer?.removeAttribute('hidden');
        topbarContext.innerHTML = monitoringTopbar;
        document.title = monitoringTitle;
        setActiveNavigation(document, true);
        pageContent.removeAttribute('aria-busy');
        workspaceUrl = null;
        persistSession(null);
        if (updateHistory) history.pushState({ [PERSISTENT_STATE_KEY]: true, monitoring: true }, '', monitoringUrl);
        window.scrollTo({ top: 0, behavior: 'instant' });
    };

    const renderNavigationError = (message) => {
        workspace.innerHTML = `<div class="alert alert-danger persistent-navigation-error" role="alert"><strong>Page could not be loaded.</strong><br>${message}</div>`;
        workspace.hidden = false;
        stationView.hidden = true;
        dock.hidden = false;
    };

    const renderWorkspaceDocument = async (parsedDocument, responseUrl, { updateHistory = true } = {}) => {
        const sourceContent = parsedDocument.querySelector('.page-content');
        const sourceTopbar = parsedDocument.querySelector('.topbar-context');
        if (!sourceContent || !sourceTopbar) throw new Error('The requested page is not an instructor workspace page.');

        const contentClone = sourceContent.cloneNode(true);
        const contentScripts = Array.from(contentClone.querySelectorAll('script'));
        contentScripts.forEach((script) => script.remove());
        const scriptTemplate = parsedDocument.getElementById('instructorPageScriptsTemplate');
        const pageScripts = scriptTemplate ? Array.from(scriptTemplate.content.querySelectorAll('script')) : [];

        clearDynamicPageAssets();
        installPageStyles(parsedDocument, responseUrl);
        workspace.replaceChildren(...Array.from(contentClone.childNodes));
        workspace.hidden = false;
        stationView.hidden = true;
        dock.hidden = false;
        footer?.removeAttribute('hidden');
        topbarContext.innerHTML = sourceTopbar.innerHTML;
        document.title = parsedDocument.title || monitoringTitle;
        setActiveNavigation(parsedDocument);
        workspaceUrl = responseUrl;
        persistSession(responseUrl);

        if (updateHistory) history.pushState({ [PERSISTENT_STATE_KEY]: true, monitoring: false, url: responseUrl }, '', responseUrl);

        await executePageScripts([...contentScripts, ...pageScripts], responseUrl);
        document.dispatchEvent(new CustomEvent('verifacex:page-mounted', { detail: { container: workspace, url: responseUrl } }));
        window.scrollTo({ top: 0, behavior: 'instant' });
    };

    const loadWorkspace = async (url, options = {}, historyOptions = {}) => {
        const targetUrl = new URL(url, window.location.href);
        activeRequest?.abort();
        activeRequest = new AbortController();
        pageContent.setAttribute('aria-busy', 'true');
        workspace.classList.add('is-loading');

        try {
            const response = await fetch(targetUrl, {
                credentials: 'same-origin',
                redirect: 'follow',
                headers: {
                    Accept: 'text/html,application/xhtml+xml',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(options.headers || {}),
                },
                ...options,
                signal: activeRequest.signal,
            });
            const contentType = response.headers.get('content-type') || '';
            if (!response.ok || !contentType.includes('text/html')) {
                throw new Error(`The server returned ${response.status}. Monitoring is still active.`);
            }

            const html = await response.text();
            const parsedDocument = new DOMParser().parseFromString(html, 'text/html');
            const finalUrl = new URL(response.url || targetUrl.href, window.location.href);
            if (!isPersistentNavigationUrl(finalUrl)) throw new Error('This destination requires a full page. Monitoring is still active.');
            await renderWorkspaceDocument(parsedDocument, finalUrl.href, historyOptions);
        } catch (error) {
            if (error.name !== 'AbortError') renderNavigationError(error.message || 'Monitoring remains active. Please try again.');
        } finally {
            pageContent.removeAttribute('aria-busy');
            workspace.classList.remove('is-loading');
        }
    };

    const handleLink = (event) => {
        if (event.defaultPrevented || isModifiedClick(event)) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.dataset.fullNavigation !== undefined) return;
        if (link.target && link.target !== '_self') return;
        if (link.getAttribute('href').startsWith('#')) return;

        const url = new URL(link.href, window.location.href);
        if (link.matches('[data-monitoring-home-link]') || url.href === monitoringUrl) {
            event.preventDefault();
            showMonitoring();
            return;
        }
        if (!isPersistentNavigationUrl(url)) return;

        event.preventDefault();
        loadWorkspace(url.href);
        document.getElementById('sidebar')?.classList.remove('show');
    };

    const handleForm = (event) => {
        if (event.defaultPrevented || stationView.contains(event.target)) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.fullNavigation !== undefined) return;

        const submitter = event.submitter;
        const method = (submitter?.formMethod || form.method || 'GET').toUpperCase();
        const action = new URL(submitter?.formAction || form.action || workspaceUrl || window.location.href, window.location.href);
        if (!isPersistentNavigationUrl(action)) return;

        event.preventDefault();
        let formData;
        try {
            formData = new FormData(form, submitter || undefined);
        } catch (error) {
            formData = new FormData(form);
            if (submitter?.name) formData.append(submitter.name, submitter.value);
        }

        if (method === 'GET') {
            action.search = new URLSearchParams(Array.from(formData.entries()).filter(([, value]) => typeof value === 'string')).toString();
            loadWorkspace(action.href);
            return;
        }

        loadWorkspace(action.href, { method, body: formData });
    };

    document.addEventListener('click', handleLink);
    document.addEventListener('submit', handleForm);
    dock.querySelector('[data-return-to-monitoring]')?.addEventListener('click', () => showMonitoring());
    window.addEventListener('popstate', (event) => {
        if (event.state?.[PERSISTENT_STATE_KEY] && event.state.monitoring) {
            showMonitoring({ updateHistory: false });
            return;
        }
        if (isPersistentNavigationUrl(new URL(window.location.href))) {
            loadWorkspace(window.location.href, {}, { updateHistory: false });
        }
    });
    window.addEventListener('pagehide', () => dockObserver.disconnect(), { once: true });

    const requestedWorkspace = new URL(window.location.href).searchParams.get('workspace');
    persistSession(requestedWorkspace || null);
    history.replaceState({ [PERSISTENT_STATE_KEY]: true, monitoring: true }, '', monitoringUrl);
    if (requestedWorkspace) {
        const restoreUrl = new URL(requestedWorkspace, window.location.origin);
        if (isPersistentNavigationUrl(restoreUrl)) loadWorkspace(restoreUrl.href);
    }
};

if (stationPage) initializePersistentInstructorShell(stationPage);

stationPage?.querySelectorAll('[data-station-dialog]').forEach(button => {
    const dialog = document.getElementById(button.dataset.stationDialog);
    button.addEventListener('click', () => {
        if (!dialog.open) dialog.showModal();
    });
    dialog.querySelector('[data-close-station-dialog]').addEventListener('click', () => dialog.close());
});

if (enableButton) {
    const requirePermission = () => {
        enableButton.hidden = false;
        notice.textContent = 'Browser permission is required. Enable Camera A to continue. Camera B is optional.';
    };

    window.addEventListener('verifacex:camera-permission-required', requirePermission);
    window.addEventListener('verifacex:camera-device-warning', (event) => {
        notice.textContent = event.detail?.message || 'Camera availability changed. Refresh camera devices.';
    });
    window.addEventListener('verifacex:session-closed', () => {
        enableButton.hidden = true;
        restartButton.disabled = true;
        notice.textContent = 'Session Closed. Camera monitoring has stopped.';
    });

    enableButton.addEventListener('click', () => {
        enableButton.hidden = true;
        notice.textContent = 'Enabling Camera A. Start optional Camera B separately.';
        window.dispatchEvent(new CustomEvent('verifacex:enable-cameras'));
    });
    restartButton.addEventListener('click', () => {
        enableButton.hidden = true;
        notice.textContent = 'Restarting camera monitoring...';
        window.dispatchEvent(new CustomEvent('verifacex:restart-cameras'));
    });
    refreshButton?.addEventListener('click', () => {
        notice.textContent = 'Refreshing available camera devices...';
        window.dispatchEvent(new CustomEvent('verifacex:refresh-cameras'));
    });
}
