<style>
.portal-chart-control{display:flex;justify-content:flex-end;align-items:center;gap:6px;margin:8px 0;color:var(--vx-text-muted);font-size:.75rem}.portal-chart-control select{padding:4px 8px;border:1px solid var(--vx-border);border-radius:6px;background:var(--vx-surface);color:var(--vx-text)}
</style>
<script>
window.addEventListener('load', () => {
    if (!window.Chart?.getChart) return;
    document.querySelectorAll('canvas').forEach(canvas => {
        const original = Chart.getChart(canvas);
        if (!original || !['bar', 'line', 'pie', 'doughnut'].includes(original.config.type)) return;
        const source = JSON.parse(JSON.stringify(original.data));
        const initial = original.config.type;
        const control = document.createElement('label');
        control.className = 'portal-chart-control';
        control.textContent = 'Graph ';
        const select = document.createElement('select');
        select.setAttribute('aria-label', 'Graph type: ' + (canvas.getAttribute('aria-label') || 'Analytics'));
        for (const [value, title] of [['bar','Bar'],['line','Line'],['doughnut','Donut'],['pie','Pie']]) select.add(new Option(title,value));
        select.value = initial;
        control.append(select);
        canvas.parentElement.before(control);
        const palette = ['#0a8a62','#e0a53f','#c0392b','#3a7fc1','#8465bc','#738a80'];
        select.addEventListener('change', () => {
            const type = select.value;
            const circular = ['pie','doughnut'].includes(type);
            const css = getComputedStyle(document.documentElement);
            const ink = css.getPropertyValue('--vx-text-muted').trim();
            const grid = css.getPropertyValue('--vx-border').trim();
            let data = JSON.parse(JSON.stringify(source));
            if (circular && source.datasets.length > 1) {
                data = { labels: source.datasets.map(d => d.label), datasets: [{ data: source.datasets.map(d => d.data.reduce((sum,n) => sum + Number(n || 0),0)), backgroundColor: source.datasets.map((d,i) => typeof d.backgroundColor === 'string' ? d.backgroundColor : palette[i % palette.length]) }] };
            }
            data.datasets.forEach((d,i) => {
                d.fill = false;
                delete d.stack;
                d.borderWidth = type === 'line' ? 2 : 0;
                d.pointRadius = 2;
                d.borderColor = typeof d.borderColor === 'string' ? d.borderColor : palette[i % palette.length];
                if (circular && !Array.isArray(d.backgroundColor)) d.backgroundColor = data.labels.map((_,index) => palette[index % palette.length]);
            });
            Chart.getChart(canvas)?.destroy();
            new Chart(canvas, { type, data, options: {
                responsive:true, maintainAspectRatio:false, animation:false,
                plugins:{legend:{display:circular || data.datasets.length>1,position:'bottom',labels:{color:ink,boxWidth:8,font:{size:10}}}},
                ...(circular ? {} : {scales:{x:{stacked:type==='bar' && data.datasets.length>1,ticks:{color:ink},grid:{display:false}},y:{stacked:type==='bar' && data.datasets.length>1,beginAtZero:true,ticks:{color:ink,precision:0},grid:{color:grid}}}})
            }});
        });
    });
});
</script>
