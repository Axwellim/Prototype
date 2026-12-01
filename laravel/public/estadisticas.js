(() => {
    'use strict';

    const numbers = new Intl.NumberFormat('es-EC');
    const wrapLabel = label => String(label).match(/.{1,23}(?:\s|$)|\S{1,23}/g)?.map(s => s.trim()) || [String(label)];
    function chartTheme() {
        const dark = document.documentElement.dataset.bsTheme === 'dark';
        return {text: dark ? '#c3d4cd' : '#666666', grid: dark ? '#3b4c46' : 'rgba(0,0,0,0.1)'};
    }
    function drawCharts(root = document) {
    if (typeof window.Chart !== 'function') return;
    root.querySelectorAll('[data-stats-chart]').forEach(container => {
        const box = container.querySelector('.stats-canvas');
        const canvas = box.querySelector('canvas');
        if (Chart.getChart(canvas)) return;
        try {
            const data = JSON.parse(container.dataset.statsChart);
            if (!data.labels.length) return;
            box.hidden = false;
            box.style.height = '340px';
            box.style.minWidth = `${Math.max(280, data.labels.length * 100)}px`;
            const datasets = data.datasets || [{label: 'Documentos', data: data.values, backgroundColor: data.color}];
            const grouped = datasets.length > 1;
            const colors = chartTheme();
            const valueScale = {beginAtZero: true, border: {color: colors.grid}, grid: {color: colors.grid}, ticks: {color: colors.text, precision: 0, maxTicksLimit: 6}, title: {display: true, color: colors.text, text: 'Documentos'}};
            const labelScale = {stacked: false, border: {color: colors.grid}, grid: {display: false}, ticks: {color: colors.text, maxRotation: 0, autoSkip: false, callback(value) { return wrapLabel(this.getLabelForValue(value)); }}};
            valueScale.stacked = false;
            new Chart(canvas, {
                type: 'bar',
                data: {labels: data.labels, datasets: datasets.map(d => ({...d, grouped: true, borderRadius: grouped ? 0 : 4, barPercentage: 1, categoryPercentage: 0.65, ...(grouped ? {} : {maxBarThickness: 42})}))},
                options: {
                    indexAxis: 'x', responsive: true, maintainAspectRatio: false,
                    animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : {duration: 250},
                    plugins: {legend: {display: grouped, position: 'bottom', labels: {color: colors.text}, onClick() {}}, tooltip: {callbacks: {label(context) { return `${context.dataset.label}: ${numbers.format(context.raw)}`; }}}},
                    scales: {x: labelScale, y: valueScale},
                },
            });
            container.querySelector('[data-chart-fallback]').hidden = true;
        } catch {
            box.hidden = true;
            container.querySelector('[data-chart-fallback]').textContent = 'No se pudo mostrar el gráfico. Consulta los valores en la tabla de esta sección.';
        }
    });
    }
    drawCharts();
    window.addEventListener('apariencia:cambio', () => {
        const colors = chartTheme();
        document.querySelectorAll('[data-stats-chart] canvas').forEach(canvas => {
            const chart = window.Chart?.getChart(canvas);
            if (!chart) return;
            for (const scale of Object.values(chart.options.scales)) {
                scale.ticks.color = colors.text;
                if (scale.title) scale.title.color = colors.text;
                scale.grid.color = colors.grid;
                scale.border.color = colors.grid;
            }
            chart.options.plugins.legend.labels.color = colors.text;
            chart.update('none');
        });
    });
    const form = document.getElementById('stats-filter-form');
    const feedback = document.getElementById('stats-feedback');
    if (!form || !feedback) return;
    let pending, sequence = 0;
    const from = form.elements.desde, to = form.elements.hasta;
    const valid = () => {
        to.setCustomValidity(from.value && to.value && to.value < from.value ? 'La fecha final debe ser igual o posterior a la inicial.' : '');
        return form.reportValidity();
    };
    async function update(url, pushHistory = true) {
        const request = ++sequence;
        pending?.abort();
        pending = new AbortController();
        const previous = document.getElementById('stats-results');
        previous.setAttribute('aria-busy', 'true');
        feedback.textContent = 'Actualizando resultados…';
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: pending.signal, credentials: 'same-origin'});
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw new Error(body.errors ? Object.values(body.errors).flat().join(' ') : 'No se pudieron actualizar los resultados.');
            }
            const body = await response.json();
            if (request !== sequence) return;
            const template = document.createElement('template');
            template.innerHTML = body.html;
            const next = template.content.querySelector('#stats-results');
            const totalsTemplate = document.createElement('template');
            totalsTemplate.innerHTML = body.totales ?? '';
            const nextTotals = totalsTemplate.content.querySelector('#stats-totals');
            if (!next || !nextTotals) throw new Error('La respuesta no contiene resultados válidos.');
            previous.querySelectorAll('canvas').forEach(c => window.Chart?.getChart(c)?.destroy());
            previous.replaceWith(next);
            document.getElementById('stats-totals')?.replaceWith(nextTotals);
            drawCharts(next);
            if (pushHistory) history.pushState(null, '', url);
            const total = nextTotals.querySelector('#stats-total').textContent.trim();
            feedback.textContent = `Resultados actualizados: ${total} ${total === '1' ? 'documento' : 'documentos'}.`;
        } catch (error) {
            if (request !== sequence || error.name === 'AbortError') return;
            feedback.textContent = `${error.message} Se conservan los últimos resultados aplicados, indicados debajo.`;
        } finally {
            if (request === sequence) document.getElementById('stats-results').setAttribute('aria-busy', 'false');
        }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!valid()) return;
        const url = new URL(form.action || location.href);
        url.search = '';
        for (const [name, value] of new FormData(form)) if (value) url.searchParams.set(name, value);
        update(url);
    });
    form.addEventListener('change', () => { if (valid()) form.requestSubmit(); });
    form.querySelector('a').addEventListener('click', event => {
        event.preventDefault();
        for (const el of form.querySelectorAll('input,select')) el.value = el.name === 'agrupacion' ? 'mes' : '';
        to.setCustomValidity('');
        update(new URL(form.querySelector('a').href));
    });
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        for (const el of form.querySelectorAll('input,select')) el.value = url.searchParams.get(el.name) || (el.name === 'agrupacion' ? 'mes' : '');
        to.setCustomValidity('');
        update(url, false);
    });
})();
