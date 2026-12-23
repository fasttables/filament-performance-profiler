{{--
    Filament Performance Profiler badge. Plain JavaScript in a shadow root: it adds no Alpine components and
    no elements to the page's own DOM, so it does not change the numbers it reports.
--}}
<div id="filament-performance-profiler" data-settings="{{ json_encode($settings) }}"></div>
<script data-navigate-once>
(() => {
    if (window.__filamentPerformanceProfiler) {
        return
    }

    const host = document.getElementById('filament-performance-profiler')
    const settings = JSON.parse(host.dataset.settings)
    const state = {
        load: null,
        updates: [],
        open: localStorage.getItem('filament-performance-profiler.open') === '1',
        navigated: false,
    }
    window.__filamentPerformanceProfiler = state

    // Long animation frames carry the time spent in scripts (Chrome and Edge). The buffer keeps
    // the frames from before this script ran, so the page load is covered too.
    const frames = []
    let framesSupported = false
    try {
        new PerformanceObserver((list) => frames.push(...list.getEntries())).observe({ type: 'long-animation-frame', buffered: true })
        framesSupported = true
    } catch (e) {}

    const fmtMs = (ms) => (ms == null || Number.isNaN(ms) ? '–' : ms >= 1000 ? `${(ms / 1000).toFixed(1)} s` : `${Math.round(ms)} ms`)
    const fmtBytes = (b) => (!b ? '–' : b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`)
    const fmtInt = (n) => (n == null ? '–' : Number(n).toLocaleString('en'))
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

    const serverTiming = (entry) => Object.fromEntries((entry?.serverTiming || []).map((t) => [t.name, t]))

    // Script time in long frames that overlap [from, to].
    function scriptTime(from, to) {
        let total = 0
        const sources = {}
        for (const frame of frames) {
            if (frame.startTime > to || frame.startTime + frame.duration < from) {
                continue
            }
            for (const script of frame.scripts || []) {
                total += script.duration
                const name = (script.sourceURL || 'inline').split('/').pop().split('?')[0] || 'inline'
                sources[name] = (sources[name] || 0) + script.duration
            }
        }
        const top = Object.entries(sources).sort((a, b) => b[1] - a[1]).slice(0, 3)

        return { total, top }
    }

    function counts() {
        const rows = document.querySelectorAll(settings.rowSelector)
        const first = rows[0]
        let visible = 0
        const limit = Math.min(rows.length, 20000)
        for (let i = 0; i < limit; i++) {
            const r = rows[i].getBoundingClientRect()
            if (r.bottom > 0 && r.top < innerHeight && r.height > 0) {
                visible++
            }
        }
        const virtual = document.querySelector('.ft-ctn [aria-rowcount]')
        // aria-rowcount counts the header rows too; the first data row's aria-rowindex says how many there are.
        const headerRows = virtual && first ? Math.max(0, (Number(first.getAttribute('aria-rowindex')) || 1) - 1) : 0
        const within = (el) => el.getElementsByTagName('*').length + 1
        const componentsIn = (el) => el.querySelectorAll('[x-data]').length + (el.matches('[x-data]') ? 1 : 0)

        // What each column costs in one row: the cells of the first row, named by the header.
        let columns = []
        if (first && first.tagName === 'TR') {
            // A table that keeps its header in a table of its own (sticky headers, virtual rows) has no thead here.
            let scope = first.closest('table')
            while (scope && !scope.querySelector('thead tr') && !scope.matches('.fi-ta, body')) {
                scope = scope.parentElement
            }
            // A stacked-on-mobile table has a "Sort by" row in its head as well: take the row with a cell per column.
            const headers = [...(scope?.querySelectorAll('thead tr') || [])]
                .find((tr) => tr.children.length === first.children.length)?.children || []
            columns = [...first.children].map((cell, i) => ({
                name: cell.matches('.fi-ta-selection-cell') ? 'Select checkbox'
                    : cell.querySelector('.fi-ta-actions') ? 'Actions'
                    : (headers[i]?.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40) || `Column ${i + 1}`,
                elements: within(cell),
                components: componentsIn(cell),
            })).sort((a, b) => b.elements - a.elements)
        }

        let polls = 0
        try {
            polls = document.evaluate("count(//*[@*[starts-with(name(), 'wire:poll')]])", document, null, XPathResult.NUMBER_TYPE, null).numberValue
        } catch (e) {}

        return {
            columns,
            fields: document.querySelectorAll('.fi-fo-field').length,
            widgets: document.querySelectorAll('.fi-wi-widget').length,
            polls,
            rows: rows.length,
            visible,
            total: virtual ? Number(virtual.getAttribute('aria-rowcount')) - headerRows : rows.length,
            virtual: Boolean(virtual),
            elements: document.getElementsByTagName('*').length,
            perRow: first ? first.getElementsByTagName('*').length : 0,
            components: document.querySelectorAll('[x-data]').length,
            componentsPerRow: first ? componentsIn(first) : 0,
        }
    }

    // The usual fix for each stage depends on what the page is made of.
    const ADVICE = {
        SQL: {
            any: 'Most of the wait is the database. Add indexes for the columns you sort and filter on, eager load relations with ->with(), and select fewer columns.',
            widgets: 'Most of the wait is the database. Cache the numbers the widgets show, add indexes for their queries, and lazy load slow widgets so the page does not wait for them.',
        },
        PHP: {
            any: 'Most of the wait is PHP building the page. Look for slow work in mount(), in closures and in Blade views, and run no queries inside a loop.',
            table: 'Most of the wait is PHP building the page, often Blade rendering every row. Use fewer columns, keep formatStateUsing() and other column closures cheap, and run no queries inside a column.',
            form: 'Most of the wait is PHP building the form. Load select options with a search or ->preload() only where needed, keep closures such as ->options() and ->visible() cheap, and put rarely used fields in a modal or on another page.',
            widgets: 'Most of the wait is PHP building the widgets. Lazy load them (the default) so each one renders in its own request, and cache what they compute.',
        },
        Download: {
            any: 'Most of the wait is downloading HTML. Check that gzip or Brotli compression is on.',
            table: 'Most of the wait is downloading HTML. Show fewer rows per page, and check that gzip or Brotli compression is on.',
        },
        Assets: {
            any: 'Most of the wait is loading CSS, JavaScript and fonts. On php artisan serve, requests wait for each other: set PHP_CLI_SERVER_WORKERS=4, or use a real local server.',
        },
        JavaScript: {
            any: 'Most of the wait is JavaScript: Livewire and Alpine start every component in the page. Put fewer interactive parts in the page.',
            table: 'Most of the wait is JavaScript: Livewire and Alpine start every component in the page. Show fewer rows per page, or fewer interactive parts per row (copyable text, tooltips, action groups).',
            form: 'Most of the wait is JavaScript: every select, date picker, editor and repeater item starts its own Alpine component. Use fewer fields in one page, simpler fields (->native() selects and date pickers), and collapsed or shorter repeaters.',
            widgets: 'Most of the wait is JavaScript, mostly charts and widgets starting. Show fewer widgets at once, and lazy load the ones below the fold.',
        },
        'Parse, style, layout': {
            any: 'Most of the wait is the browser parsing, styling and laying out the page. Put fewer elements in the page.',
            table: 'Most of the wait is the browser parsing, styling and laying out the page. Show fewer rows and columns, and keep cells simple.',
            form: 'Most of the wait is the browser parsing, styling and laying out the form. Use fewer fields in one page: a wizard, or a modal for the rarely used ones. Tabs do not help, they keep every field in the page.',
        },
    }

    // What the page is mostly made of: a table, a form or widgets.
    const pageKind = (c) => (c.rows >= 20 ? 'table' : c.fields >= 10 ? 'form' : c.widgets >= 2 ? 'widgets' : c.rows ? 'table' : c.fields ? 'form' : c.widgets ? 'widgets' : 'any')
    const advice = (stage, c) => ADVICE[stage][pageKind(c)] || ADVICE[stage].any

    function stagesOf(m) {
        const stages = {
            SQL: m.sql,
            PHP: m.app != null ? Math.max(0, m.app - (m.sql || 0)) : null,
            Download: m.download,
            Assets: m.assets,
            JavaScript: m.js,
            'Parse, style, layout': m.other,
        }

        return Object.entries(stages).filter(([, v]) => v != null)
    }

    function verdict(m, c) {
        const notes = []
        const stages = stagesOf(m).sort((a, b) => b[1] - a[1])
        if (stages.length && m.total >= 500) {
            const [name, ms] = stages[0]
            notes.push(`<b>Biggest stage: ${esc(name)} (${Math.round((ms / m.total) * 100)}%).</b> ${esc(advice(name, c))}`)
        } else if (m.total < 500) {
            notes.push('<b>Fast.</b> Nothing to fix here.')
        }
        if (m.repeat) {
            const [model, relation] = (m.relation || '').split('::')
            let note = `<b>Possible N+1:</b> <code>${esc(m.repeat)}</code>.`
            if (relation) {
                note += ` Each ${esc(model)} loads its <code>${esc(relation)}</code> relation with a query of its own`
                note += m.source ? `, from <code>${esc(m.source)}</code>.` : '.'
                note += ` Load them all in one query: <code>->with('${esc(relation)}')</code>`
                note += c.rows ? `, in a table <code>->modifyQueryUsing(fn ($query) => $query->with('${esc(relation)}'))</code>.` : '.'
            } else if (m.source) {
                note += ` It runs from <code>${esc(m.source)}</code>. Run it once outside the loop, or eager load the relation with <code>->with()</code>.`
            } else {
                note += ' Eager load the relation with <code>->with()</code>.'
            }
            notes.push(note)
        }
        const browser = (m.js || 0) + (m.other || 0)
        if (!c.virtual && settings.suggestVirtualRows && (c.rows >= settings.manyRows || (browser >= settings.slowBrowserMs && c.rows >= 100))) {
            notes.push(
                `<b>This time grows with the rows in the page:</b> ${fmtInt(c.rows)} rows of about ${fmtInt(c.perRow)} elements each, ` +
                    `with about ${fmtInt(c.visible)} on screen. Fewer rows per page fixes it. If users need all of them on one page, ` +
                    `virtual rows keep only the rows near the screen in the page: ` +
                    `<a href="https://fasttables.com/?utm_source=filament-performance-profiler&utm_medium=package" target="_blank" rel="noopener">Fast Tables</a> ` +
                    `(paid, by the author of this profiler) does that for a Filament table with <code>->fast()</code>.`,
            )
        }
        if (c.virtual) {
            notes.push(`<b>Virtual rows on:</b> ${fmtInt(c.rows)} of ${fmtInt(c.total)} rows are in the page.`)
        }
        if (c.polls >= 3) {
            notes.push(`<b>${fmtInt(c.polls)} polling components:</b> each one sends a request on a timer. Use a longer interval, or <code>->poll(null)</code> / <code>$pollingInterval = null</code> where live numbers are not needed.`)
        }
        if (!framesSupported) {
            notes.push('This browser does not report script time. Use Chrome or Edge to split JavaScript from layout.')
        }

        return notes
    }

    function measureLoad() {
        const nav = performance.getEntriesByType('navigation')[0]
        if (!nav) {
            return
        }
        // Ready: the HTML is parsed, deferred scripts ran, and the long frames after it ended.
        // Images and other late resources do not count.
        const lastFrame = Math.max(0, ...frames.map((f) => f.startTime + f.duration))
        const end = Math.max(nav.domContentLoadedEventEnd, lastFrame)
        const st = serverTiming(nav)
        const browser = Math.max(0, end - nav.responseEnd)
        const scripts = scriptTime(nav.responseEnd, end)
        const js = framesSupported ? Math.min(scripts.total, browser) : null
        // Waiting for CSS, JavaScript and fonts that the page needs before it is ready.
        const blocking = performance.getEntriesByType('resource')
            .filter((e) => ['script', 'link', 'css'].includes(e.initiatorType) && e.responseEnd <= nav.domContentLoadedEventEnd + 1)
        const assetsEnd = Math.max(nav.responseEnd, ...blocking.map((e) => e.responseEnd))
        const assets = framesSupported
            ? Math.max(0, assetsEnd - nav.responseEnd - scriptTime(nav.responseEnd, assetsEnd).total)
            : null
        state.load = {
            kind: 'Page load',
            total: end - nav.requestStart,
            server: nav.responseStart - nav.requestStart,
            boot: st.boot?.duration,
            sql: st.db?.duration,
            queries: st.db?.description,
            app: st.app?.duration,
            repeat: st.repeat?.description,
            relation: st.relation?.description,
            source: st.source?.description,
            download: nav.responseEnd - nav.responseStart,
            bytes: nav.decodedBodySize,
            assets,
            js,
            other: js == null ? browser : Math.max(0, browser - js - (assets || 0)),
            topScripts: scripts.top,
            counts: counts(),
        }
        render()
    }

    // Wait until the page has been quiet for a second (no long frames), at least 1 s and at most 30 s.
    function whenQuiet(callback, since = performance.now()) {
        const started = performance.now()
        const check = () => {
            // Counting from the start of the wait too: the entry of a long frame arrives after it ends.
            const lastFrame = Math.max(since, started, ...frames.map((f) => f.startTime + f.duration))
            if (performance.now() - lastFrame > 1000 || performance.now() - started > 30000) {
                callback()
            } else {
                setTimeout(check, 250)
            }
        }
        setTimeout(check, 250)
    }

    function watchLivewire() {
        if (!window.Livewire || state.hooked) {
            return
        }
        state.hooked = true
        window.Livewire.hook('request', ({ url, succeed }) => {
            const start = performance.now()
            succeed(() => {
                const received = performance.now()
                setTimeout(() => requestAnimationFrame(() => setTimeout(() => {
                    const done = performance.now()
                    const path = new URL(url, location.href).pathname
                    const entry = performance.getEntriesByType('resource')
                        .filter((e) => e.startTime >= start - 50 && new URL(e.name).pathname === path)
                        .pop()
                    const st = serverTiming(entry)
                    const browser = done - received
                    const update = {
                        kind: 'Livewire update',
                        at: new Date(),
                        total: done - start,
                        server: entry ? entry.responseStart - entry.requestStart : null,
                        sql: st.db?.duration,
                        queries: st.db?.description,
                        app: st.app?.duration,
                        repeat: st.repeat?.description,
            relation: st.relation?.description,
            source: st.source?.description,
                        download: entry ? entry.responseEnd - entry.responseStart : null,
                        bytes: entry?.decodedBodySize,
                        js: null,
                        other: browser,
                        counts: counts(),
                        pending: framesSupported,
                    }
                    state.updates.unshift(update)
                    // Long-frame entries arrive a little later than the frames themselves.
                    if (framesSupported) {
                        whenQuiet(() => {
                            const js = Math.min(scriptTime(start, done).total, browser + (update.download || 0))
                            update.js = Math.min(js, browser)
                            update.other = Math.max(0, browser - update.js)
                            update.pending = false
                            render()
                        }, done)
                    }
                    state.updates.length = Math.min(state.updates.length, 10)
                    render()
                })))
            })
        })
    }
    document.addEventListener('livewire:init', watchLivewire)
    watchLivewire()
    document.addEventListener('livewire:navigated', () => {
        if (state.load) {
            state.navigated = true
            state.load.counts = counts()
            render()
        }
    })

    const columnCost = (col, c) => `${fmtInt(col.elements)} elements${col.components ? `, ${fmtInt(col.components)} ${col.components === 1 ? 'component' : 'components'}` : ''} (${Math.round((col.elements / Math.max(1, c.perRow)) * 100)}% of the row)`

    function markdown() {
        const m = state.load
        if (!m) {
            return ''
        }
        const c = m.counts
        const lines = [
            '| Filament Performance Profiler | |',
            '|---|---:|',
            `| Ready after | ${fmtMs(m.total)} |`,
            ...stagesOf(m).map(([name, ms]) => `| ${name} | ${fmtMs(ms)} (${Math.round((ms / m.total) * 100)}%) |`),
            `| HTML | ${fmtBytes(m.bytes)} |`,
            ...(c.rows ? [`| Rows in the page | ${fmtInt(c.rows)}${c.virtual ? ` of ${fmtInt(c.total)}` : ''} |`] : []),
            ...(c.fields ? [`| Form fields | ${fmtInt(c.fields)} |`] : []),
            ...(c.widgets ? [`| Widgets | ${fmtInt(c.widgets)} |`] : []),
            `| DOM elements | ${fmtInt(c.elements)}${c.rows ? ` (${fmtInt(c.perRow)} per row)` : ''} |`,
            `| Alpine components | ${fmtInt(c.components)}${c.rows ? ` (${fmtInt(c.componentsPerRow)} per row)` : ''} |`,
            ...c.columns.slice(0, 5).map((col) => `| Column: ${col.name.replace(/\|/g, '/')} | ${columnCost(col, c)} |`),
        ]
        if (m.queries) {
            lines.push(`| Queries | ${m.queries} |`)
        }
        if (m.repeat) {
            lines.push(`| Possible N+1 | ${[m.repeat.split(' ')[0], m.relation, m.source].filter(Boolean).join(' · ')} |`)
        }

        return lines.join('\n')
    }

    const root = host.attachShadow({ mode: 'open' })

    function row(label, value, hint = '') {
        return `<tr><th>${esc(label)}</th><td>${esc(value)}${hint ? ` <span class="dim">${esc(hint)}</span>` : ''}</td></tr>`
    }

    function block(m) {
        const c = m.counts
        const pct = (ms) => (ms == null || !m.total ? '' : `${Math.round((ms / m.total) * 100)}%`)
        let html = '<table>'
        html += row('Ready after', fmtMs(m.total))
        html += row('Server', fmtMs(m.server), m.boot != null ? `boot ${fmtMs(m.boot)}` : 'no Server-Timing header')
        if (m.sql != null) {
            html += row('  SQL', fmtMs(m.sql), `${m.queries} · ${pct(m.sql)}`)
            html += row('  PHP', fmtMs(Math.max(0, m.app - m.sql)), pct(Math.max(0, m.app - m.sql)))
        }
        html += row('Download', fmtMs(m.download), `${fmtBytes(m.bytes)} · ${pct(m.download)}`)
        if (m.assets != null) {
            html += row('Assets', fmtMs(m.assets), `CSS, JS, fonts · ${pct(m.assets)}`)
        }
        if (m.js != null) {
            const top = (m.topScripts || []).map(([n, ms]) => `${n} ${fmtMs(ms)}`).join(', ')
            html += row('JavaScript', fmtMs(m.js), [pct(m.js), top].filter(Boolean).join(' · '))
        }
        html += row(m.js != null ? 'Parse, style, layout' : 'Browser', fmtMs(m.other), pct(m.other))
        if (c.rows) {
            html += row('Rows in the page', c.virtual ? `${fmtInt(c.rows)} of ${fmtInt(c.total)}` : fmtInt(c.rows), `${fmtInt(c.visible)} on screen`)
        }
        if (c.fields) {
            html += row('Form fields', fmtInt(c.fields))
        }
        if (c.widgets) {
            html += row('Widgets', fmtInt(c.widgets), c.polls ? `${fmtInt(c.polls)} polling` : '')
        }
        html += row('DOM elements', fmtInt(c.elements), c.rows ? `${fmtInt(c.perRow)} per row` : '')
        html += row('Alpine components', fmtInt(c.components), c.rows ? `${fmtInt(c.componentsPerRow)} per row` : '')
        html += '</table>'
        if (c.columns.length) {
            html += '<h5>One row, by column</h5><table>'
            html += c.columns.slice(0, 5).map((col) => row(col.name, columnCost(col, c))).join('')
            html += '</table>'
        }
        html += verdict(m, c).map((n) => `<p>${n}</p>`).join('')

        return html
    }

    function render() {
        const m = state.load
        const latest = state.updates[0] || m
        const total = latest ? latest.total : null
        const level = total == null ? 'wait' : total < 1000 ? 'good' : total < 3000 ? 'ok' : 'bad'
        const label = total == null ? 'Profiling…' : `${fmtMs(total)}${latest.counts.rows ? ` · ${fmtInt(latest.counts.rows)} rows` : ''}`
        let panel = ''
        if (state.open) {
            panel = '<div class="panel"><header><b>Filament Performance Profiler</b><span><button data-copy>Copy as Markdown</button> <button data-close>Close</button></span></header>'
            panel += m ? `<h4>Page load${state.navigated ? ' <span class="dim">(first page; counts are current)</span>' : ''}</h4>${block(m)}` : '<p>Measuring the page load…</p>'
            for (const u of state.updates) {
                panel += `<h4>Livewire update <span class="dim">${u.at.toLocaleTimeString()}</span></h4>${block(u)}`
            }
            panel += '</div>'
        }
        root.innerHTML = `<style>
            :host { all: initial; }
            * { box-sizing: border-box; font-family: ui-sans-serif, system-ui, sans-serif; }
            .wrap { position: fixed; right: 16px; bottom: 16px; z-index: 2147483000; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
            .badge { border: 0; border-radius: 999px; padding: 6px 12px; font-size: 12px; font-weight: 600; color: #fff; cursor: pointer; box-shadow: 0 2px 8px rgb(0 0 0 / .25); }
            .good { background: #15803d; } .ok { background: #b45309; } .bad { background: #b91c1c; } .wait { background: #374151; }
            .panel { width: min(440px, calc(100vw - 32px)); max-height: 70vh; overflow: auto; background: #111827; color: #e5e7eb; border-radius: 12px; padding: 12px 14px; font-size: 12px; line-height: 1.45; box-shadow: 0 8px 30px rgb(0 0 0 / .35); }
            header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 13px; }
            header button { background: #374151; color: #e5e7eb; border: 0; border-radius: 6px; padding: 3px 8px; font-size: 11px; cursor: pointer; }
            h4 { margin: 12px 0 4px; font-size: 12px; color: #fff; }
            h5 { margin: 8px 0 2px; font-size: 11px; font-weight: 600; color: #d1d5db; }
            table { width: 100%; border-collapse: collapse; }
            th { text-align: left; font-weight: 400; color: #9ca3af; white-space: pre; padding: 1px 8px 1px 0; vertical-align: top; }
            td { text-align: right; padding: 1px 0; }
            .dim { color: #9ca3af; }
            p { margin: 8px 0 0; }
            code { font-family: ui-monospace, monospace; font-size: 11px; color: #fcd34d; word-break: break-all; }
            a { color: #67e8f9; }
        </style><div class="wrap">${panel}<button class="badge ${level}" data-toggle title="Filament Performance Profiler">⏱ ${esc(label)}</button></div>`
    }

    root.addEventListener('click', (event) => {
        const target = event.target.closest('button')
        if (!target) {
            return
        }
        if (target.hasAttribute('data-toggle') || target.hasAttribute('data-close')) {
            state.open = target.hasAttribute('data-toggle') ? !state.open : false
            localStorage.setItem('filament-performance-profiler.open', state.open ? '1' : '0')
            render()
        }
        if (target.hasAttribute('data-copy')) {
            navigator.clipboard?.writeText(markdown()).then(() => {
                target.textContent = 'Copied'
                setTimeout(render, 1200)
            })
        }
    })

    render()
    const start = () => whenQuiet(measureLoad, 0)
    document.readyState === 'complete' ? start() : addEventListener('load', start, { once: true })
})()
</script>
