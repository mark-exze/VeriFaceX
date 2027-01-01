<script>
    (() => {
        const sidebar = document.getElementById('sidebar');
        const toggle = document.getElementById('menuToggle');
        const opener = document.querySelector('[data-sidebar-opener]');
        const mobile = window.matchMedia('(max-width: 768px)');
        let collapsed = false;
        try { collapsed = localStorage.getItem('verifacex.sidebar.collapsed') === 'true'; } catch {}

        function syncSidebar() {
            const open = mobile.matches ? sidebar.classList.contains('show') : !collapsed;
            document.body.classList.toggle('sidebar-collapsed', !mobile.matches && collapsed);
            document.body.classList.toggle('menu-open', mobile.matches && open);
            document.getElementById('sidebarBackdrop')?.classList.toggle('show', mobile.matches && open);
            sidebar.inert = !open;
            toggle.setAttribute('aria-expanded', String(open));
            opener?.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Collapse navigation' : 'Expand navigation');
        }

        window.toggleSidebar = () => {
            if (mobile.matches) sidebar.classList.toggle('show');
            else {
                collapsed = !collapsed;
                try { localStorage.setItem('verifacex.sidebar.collapsed', String(collapsed)); } catch {}
            }
            syncSidebar();
        };
        function openFromHeader() {
            const open = mobile.matches ? sidebar.classList.contains('show') : !collapsed;
            if (!open) window.toggleSidebar();
        }
        opener?.addEventListener('click', openFromHeader);
        opener?.addEventListener('pointerenter', event => {
            if (event.pointerType === 'mouse') openFromHeader();
        });
        window.closeSidebar = () => {
            if (mobile.matches) {
                const hadFocus = sidebar.contains(document.activeElement);
                sidebar.classList.remove('show');
                syncSidebar();
                if (hadFocus) toggle.focus();
            }
        };
        mobile.addEventListener('change', () => {
            sidebar.classList.remove('show');
            syncSidebar();
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') window.closeSidebar();
        });
        document.addEventListener('click', event => {
            if (mobile.matches && !sidebar.contains(event.target) && !toggle.contains(event.target) && !opener?.contains(event.target)) window.closeSidebar();
        });
        syncSidebar();
    })();
</script>
