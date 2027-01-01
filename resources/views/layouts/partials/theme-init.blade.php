<script>
    (() => {
        const key = 'verifacex.theme';
        const system = window.matchMedia('(prefers-color-scheme: dark)');
        let preference = null;
        try { preference = localStorage.getItem(key); } catch {}
        const valid = value => value === 'dark' || value === 'light';
        if (!valid(preference)) preference = null;

        function refreshCharts() {
            if (!window.Chart?.getChart) return;
            const css = getComputedStyle(document.documentElement);
            const ink = css.getPropertyValue('--vx-text-muted').trim();
            const grid = css.getPropertyValue('--vx-border').trim();
            document.querySelectorAll('canvas').forEach(canvas => {
                const chart = window.Chart.getChart(canvas);
                if (!chart) return;
                chart.options.color = ink;
                if (chart.options.plugins?.legend?.labels) chart.options.plugins.legend.labels.color = ink;
                for (const axis of Object.values(chart.options.scales || {})) {
                    if (axis.ticks) axis.ticks.color = ink;
                    if (axis.grid) axis.grid.color = grid;
                    if (axis.title) axis.title.color = ink;
                }
                chart.update('none');
            });
        }

        function apply() {
            const theme = preference || (system.matches ? 'dark' : 'light');
            document.documentElement.dataset.theme = theme;
            document.querySelectorAll('[data-theme-toggle]').forEach(button => {
                const label = theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
                button.setAttribute('aria-label', label);
                button.setAttribute('title', label);
                button.setAttribute('aria-pressed', String(theme === 'dark'));
            });
            refreshCharts();
        }
        window.toggleTheme = () => {
            preference = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem(key, preference); } catch {}
            apply();
        };
        system.addEventListener('change', () => { if (!preference) apply(); });
        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) {
                preference = valid(event.newValue) ? event.newValue : null;
                apply();
            }
        });
        document.addEventListener('DOMContentLoaded', apply);
        window.addEventListener('load', refreshCharts);
        document.addEventListener('verifacex:page-mounted', apply);
        // Resolve the saved/system theme before the page is painted.
        apply();
    })();
</script>
