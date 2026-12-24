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
        expanded: {},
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
        // aria-rowcount counts the header rows too. The head's own aria-rowindex says how many there are;
        // the first row in the page does not, because with virtual rows it is not always the first row.
        const headerRows = virtual
            ? Math.max(1, ...[...virtual.closest('.ft-ctn').querySelectorAll('thead tr[aria-rowindex]')].map((tr) => Number(tr.getAttribute('aria-rowindex')) || 1))
            : 0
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

    // The stages of a page load, in the order they happen. color: light theme, dark theme.
    const STAGES = {
        Network: { key: 'network', label: 'Network', slug: 'network', color: ['#cbd5e1', '#4b5563'], what: 'The time between the browser sending the request and PHP starting, and the way back: the connection, the web server and waiting for a free PHP worker.' },
        Server: { key: 'server', label: 'Server', slug: 'php', color: ['#f47230', '#e76624'], what: 'Request to first byte. The response has no Server-Timing header, so SQL and PHP are not split.' },
        SQL: { key: 'sql', label: 'SQL', slug: 'sql', color: ['#257de0', '#338ced'], what: 'The database queries of the request.' },
        PHP: { key: 'php', label: 'PHP', slug: 'php', color: ['#f47230', '#e76624'], what: 'Laravel, Livewire and Blade building the HTML, without the queries.' },
        Download: { key: 'download', label: 'Download', slug: 'download', color: ['#00b894', '#00a888'], what: 'The HTML on its way to the browser.' },
        Assets: { key: 'assets', label: 'Assets', slug: 'assets', color: ['#9ca3af', '#6b7280'], what: 'Waiting for the CSS, JavaScript and fonts the page needs before it is ready.' },
        JavaScript: { key: 'javascript', label: 'JavaScript', slug: 'javascript', color: ['#f2a600', '#d28e05'], what: 'Scripts running: mostly Livewire and Alpine starting every component in the page.' },
        'Parse, style, layout': { key: 'layout', label: 'Style and layout', slug: 'layout', color: ['#ee7fac', '#e24d8b'], what: 'The browser parsing the HTML, then styling and laying out every element, on screen or not.' },
    }

    // What the page is mostly made of: a table, a form or widgets.
    const pageKind = (c) => (c.rows >= 20 ? 'table' : c.fields >= 10 ? 'form' : c.widgets >= 2 ? 'widgets' : c.rows ? 'table' : c.fields ? 'form' : c.widgets ? 'widgets' : 'any')

    function stagesOf(m) {
        const share = (ms, min) => (ms != null && m.total && ms / m.total >= min ? ms : null)
        const split = m.sql != null && m.app != null
        const stages = {
            // Small shares of network and asset time are left out: they are not what makes a page slow.
            Network: split && m.server != null ? share(Math.max(0, m.server - m.app), 0.05) : null,
            Server: split ? null : m.server,
            SQL: split ? m.sql : null,
            PHP: split ? Math.max(0, m.app - m.sql) : null,
            Download: m.download,
            Assets: share(m.assets, 0.03),
            JavaScript: m.js,
            'Parse, style, layout': m.other,
        }

        return Object.entries(stages).filter(([, v]) => v != null)
    }

    // A page that is ready within a second has no stage worth fixing.
    const biggestStage = (m) => (m.total >= 1000 ? stagesOf(m).sort((a, b) => b[1] - a[1])[0]?.[0] : null)

    // The rows are the cause when there are many of them, or when the browser is slow with at least 100.
    const rowsAreTheCause = (m, c) => !c.virtual && (c.rows >= settings.manyRows || ((m.js || 0) + (m.other || 0) >= settings.slowBrowserMs && c.rows >= 100))

    const tip = (title, body) => `<li><b>${title}</b> ${body}</li>`

    function virtualRowsTip(m, c) {
        if (!settings.suggestVirtualRows || !rowsAreTheCause(m, c)) {
            return []
        }

        return [tip('Keep the rows out of the page.',
            `If people need all ${fmtInt(c.rows)} rows on one page, virtual rows keep only the rows near the screen in the page (about ${fmtInt(c.visible)} here). ` +
            `<a href="https://fasttables.com/?utm_source=filament-performance-profiler&utm_medium=package" target="_blank" rel="noopener">Fast Tables</a> ` +
            `(paid, by the author of this profiler) does that for a Filament table with <code>->fast()</code>.`)]
    }

    function nPlusOneTip(m, c) {
        if (!m.repeat) {
            return []
        }
        const [model, relation] = (m.relation || '').split('::')
        let body = `<code>${esc(m.repeat)}</code>.`
        if (relation) {
            body += ` Each ${esc(model)} loads its <code>${esc(relation)}</code> relation with a query of its own`
            body += m.source ? `, from <code>${esc(m.source)}</code>.` : '.'
            body += ` Load them all in one query: <code>->with('${esc(relation)}')</code>`
            body += c.rows ? `, in a table <code>->modifyQueryUsing(fn ($query) => $query->with('${esc(relation)}'))</code>.` : '.'
        } else if (m.source) {
            body += ` It runs from <code>${esc(m.source)}</code>. Run it once outside the loop, or eager load the relation with <code>->with()</code>.`
        } else {
            body += ' Eager load the relation with <code>->with()</code>.'
        }

        return [tip('Fix the possible N+1 query.', body)]
    }

    // How to fix a stage. The advice depends on what the page is made of and on what was measured.
    function fixes(name, m, c) {
        const kind = pageKind(c)
        const fewerRows = tip('Show fewer rows per page.', `This page has ${fmtInt(c.rows)}. Offer small sizes: <code>->paginated([25, 50, 100])</code>.`)
        const list = {
            Network: () => [
                tip('On a remote server, this is mostly distance.', 'Measure on the same network as your users before you change anything.'),
                tip('On your own machine it should be close to zero.', 'A large number means requests wait for a free PHP worker. With <code>php artisan serve</code>, set <code>PHP_CLI_SERVER_WORKERS=4</code>.'),
            ],
            Server: () => [
                tip('Split it first.', 'The profiler\'s middleware adds a Server-Timing header to every response. A proxy or a cache in front of the app may remove it.'),
            ],
            SQL: () => [
                ...nPlusOneTip(m, c),
                ...(kind === 'widgets' ? [tip('Cache what the widgets count.', 'Cache the numbers for a minute or more, and lazy load slow widgets so the page does not wait for them.')] : []),
                tip('Eager load relations.', 'Every relation a column or closure reads should be in <code>->with()</code>. <code>Model::preventLazyLoading()</code> finds the ones you missed.'),
                tip('Index what you sort, filter and search on.', 'Run the query with <code>EXPLAIN</code> and look for a full table scan.'),
                ...(kind === 'table' ? [tip('On a very large table, skip the count.', 'Normal pagination counts every row. <code>->paginationMode(PaginationMode::Simple)</code> does not.')] : []),
            ],
            PHP: () => ({
                table: [
                    tip('Render fewer columns.', 'A hidden column is not rendered: <code>->toggleable(isToggledHiddenByDefault: true)</code> for columns few people read.'),
                    tip('Keep column closures cheap.', '<code>formatStateUsing()</code>, <code>visible()</code> and the like run for every row. Run no query inside them.'),
                    ...(c.rows >= 100 ? [fewerRows] : []),
                ],
                form: [
                    tip('Load select options only when needed.', 'Use a search, or <code>->preload()</code> only for short lists.'),
                    tip('Keep closures cheap.', '<code>->options()</code>, <code>->visible()</code> and the like run on every render.'),
                    tip('Move rarely used fields away.', 'Put them in a modal or on another page.'),
                ],
                widgets: [
                    tip('Lazy load the widgets.', 'It is the default: each one then renders in its own request.'),
                    tip('Cache what they compute.', 'A number that changes once a minute does not need a query on every page view.'),
                ],
                any: [
                    tip('Look for slow work in <code>mount()</code>, in closures and in Blade views.', 'Run no query inside a loop.'),
                ],
            })[kind].concat([
                tip('Cache in production.', 'Run <code>php artisan optimize</code> and <code>php artisan filament:optimize</code> in your deploy script, and check that OPcache is on.'),
                tip('Keep Filament current.', 'v4.12.6 and v5.7.6 made tables and forms render much faster.'),
            ]),
            Download: () => [
                ...(m.bytes > 102400 && m.encoded && m.encoded / m.bytes > 0.9 ? [tip('Turn on compression.', `The HTML arrived uncompressed (${fmtBytes(m.bytes)}). Table HTML repeats itself, so gzip or Brotli makes it much smaller.`)] : []),
                ...(kind === 'table' && c.rows >= 50 ? [fewerRows, tip('Make each row lighter.', `One row is about ${fmtBytes(m.bytes / c.rows)} of HTML. The Style and layout stage lists what each column adds.`)] : []),
                ...virtualRowsTip(m, c),
                ...(m.bytes <= 102400 ? [tip('The page is small.', 'A slow download of a small page is the connection, not the page.')] : []),
            ],
            Assets: () => [
                tip('With <code>php artisan serve</code>, requests wait for each other.', 'Set <code>PHP_CLI_SERVER_WORKERS=4</code>, or use a real local server, before you read the numbers.'),
                tip('In production, check the cache headers.', 'CSS, JavaScript and fonts should come from the browser cache on the second visit.'),
            ],
            JavaScript: () => ({
                table: [
                    ...(c.rows >= 50 ? [fewerRows] : []),
                    tip('Put fewer interactive parts in each row.', `One row starts ${fmtInt(c.componentsPerRow)} Alpine ${c.componentsPerRow === 1 ? 'component' : 'components'}. Copyable text, tooltips, toggles and action groups each add one. Put rare actions on the record page.`),
                    ...virtualRowsTip(m, c),
                ],
                form: [
                    tip('Use simpler fields.', 'Every select, date picker, editor and repeater item starts its own Alpine component. <code>->native()</code> selects and date pickers start none.'),
                    tip('Put fewer fields in one page.', 'Collapse or shorten repeaters, and move rarely used fields to a modal.'),
                ],
                widgets: [
                    tip('Show fewer widgets at once.', 'Charts are the heavy ones. Lazy load the widgets below the fold.'),
                ],
                any: [
                    tip('Put fewer interactive parts in the page.', `It starts ${fmtInt(c.components)} Alpine components.`),
                ],
            })[kind],
            'Parse, style, layout': () => ({
                table: [
                    ...(c.rows >= 50 ? [fewerRows] : []),
                    tip('Keep cells simple.', `One row is ${fmtInt(c.perRow)} elements. Plain text is cheaper than a badge, an icon or a tooltip. The list above shows what each column adds.`),
                    ...virtualRowsTip(m, c),
                ],
                form: [
                    tip('Put fewer fields in one page.', 'Use a wizard, or a modal for the rarely used ones. Tabs do not help: they keep every field in the page.'),
                ],
                widgets: [tip('Show fewer widgets at once.', 'Each chart and table is many elements.')],
                any: [tip('Put fewer elements in the page.', `It has ${fmtInt(c.elements)}.`)],
            })[kind],
        }

        return list[name] ? list[name]() : []
    }

    // What was measured for a stage: [label, value] pairs.
    function evidence(name, m, c) {
        const columnRows = c.columns.slice(0, 5).map((col) => [`Column: ${esc(col.name)}`, esc(columnCost(col, c))])
        const facts = {
            SQL: () => [
                ['Queries', esc(m.queries || '–')],
                ...(m.repeat ? [['Most repeated', `<code>${esc(m.repeat)}</code>`]] : []),
            ],
            PHP: () => [
                ...(m.boot != null ? [['Laravel boot', fmtMs(m.boot)]] : []),
                ...(c.rows ? [['Table', `${fmtInt(c.rows)} rows × ${fmtInt(c.columns.length)} columns`]] : []),
                ...(c.fields ? [['Form fields', fmtInt(c.fields)]] : []),
                ...(c.widgets ? [['Widgets', `${fmtInt(c.widgets)}${c.polls ? `, ${fmtInt(c.polls)} polling` : ''}`]] : []),
            ],
            Download: () => [
                ['HTML', fmtBytes(m.bytes)],
                ...(m.encoded && m.bytes ? [['Sent as', m.encoded / m.bytes > 0.9 ? `${fmtBytes(m.encoded)}, not compressed` : `${fmtBytes(m.encoded)}, compressed`]] : []),
                ...(c.rows >= 20 && m.bytes ? [['Per row', `about ${fmtBytes(m.bytes / c.rows)}`]] : []),
            ],
            JavaScript: () => [
                ['Alpine components', `${fmtInt(c.components)}${c.rows ? ` (${fmtInt(c.componentsPerRow)} per row)` : ''}`],
                ...((m.topScripts || []).length ? [['Longest scripts', esc(m.topScripts.map(([n, ms]) => `${n} ${fmtMs(ms)}`).join(', '))]] : []),
            ],
            'Parse, style, layout': () => [
                ['DOM elements', `${fmtInt(c.elements)}${c.rows ? ` (${fmtInt(c.perRow)} per row)` : ''}`],
                ...(c.rows ? [['Rows', c.virtual ? `${fmtInt(c.rows)} of ${fmtInt(c.total)} in the page, ${fmtInt(c.visible)} on screen` : `${fmtInt(c.rows)} in the page, ${fmtInt(c.visible)} on screen`]] : []),
                ...columnRows,
            ],
        }

        return facts[name] ? facts[name]() : []
    }

    // Notes that belong to the page, not to one stage.
    function notes(m, c) {
        const list = []
        if (m.total < 1000) {
            list.push('<b>Fast.</b> Nothing to fix here. Open a stage to see what it measured.')
        }
        if (c.virtual) {
            list.push(`<b>Virtual rows on:</b> ${fmtInt(c.rows)} of ${fmtInt(c.total)} rows are in the page.`)
        }
        if (c.polls >= 3) {
            list.push(`<b>${fmtInt(c.polls)} polling components:</b> each one sends a request on a timer. Use a longer interval, or <code>->poll(null)</code> / <code>$pollingInterval = null</code> where live numbers are not needed.`)
        }
        if (!framesSupported) {
            list.push('This browser does not report script time. Use Chrome or Edge to split JavaScript from layout.')
        }

        return list
    }

    // Send the measurement to the app, which keeps the last ones for `php artisan filament-profiler:show`
    // and for AI coding agents (the MCP server). Sent after the measurement is complete, so it is not in it.
    function report(m) {
        if (!settings.storeUrl || !m || m.total == null) {
            return
        }
        const c = m.counts
        try {
            fetch(settings.storeUrl, {
                method: 'POST',
                keepalive: true,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    kind: m.kind === 'Page load' ? 'page_load' : 'livewire_update',
                    url: location.pathname + location.search,
                    rid: m.rid || null,
                    total: m.total,
                    stages: Object.fromEntries(stagesOf(m).map(([name, ms]) => [STAGES[name].key, ms])),
                    boot: m.boot ?? null,
                    bytes: m.bytes ?? null,
                    encoded: m.encoded ?? null,
                    queries: parseInt(m.queries, 10) || null,
                    scripts: m.topScripts || [],
                    counts: { ...c, kind: pageKind(c), columns: c.columns.slice(0, 8) },
                }),
            }).catch(() => {})
        } catch (e) {}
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
            rid: st.rid?.description,
            download: nav.responseEnd - nav.responseStart,
            bytes: nav.decodedBodySize,
            encoded: nav.encodedBodySize,
            assets,
            js,
            other: js == null ? browser : Math.max(0, browser - js - (assets || 0)),
            topScripts: scripts.top,
            counts: counts(),
        }
        render()
        report(state.load)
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
                        rid: st.rid?.description,
                        download: entry ? entry.responseEnd - entry.responseStart : null,
                        bytes: entry?.decodedBodySize,
                        encoded: entry?.encodedBodySize,
                        js: null,
                        other: browser,
                        counts: counts(),
                        pending: framesSupported,
                    }
                    state.updates.unshift(update)
                    // The open and closed rows are kept by position: forget them when the list moves.
                    Object.keys(state.expanded).filter((k) => /^(update:|u\d)/.test(k)).forEach((k) => delete state.expanded[k])
                    // Long-frame entries arrive a little later than the frames themselves.
                    if (framesSupported) {
                        whenQuiet(() => {
                            const js = Math.min(scriptTime(start, done).total, browser + (update.download || 0))
                            update.js = Math.min(js, browser)
                            update.other = Math.max(0, browser - update.js)
                            update.pending = false
                            render()
                            report(update)
                        }, done)
                    } else {
                        report(update)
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
            ...stagesOf(m).map(([name, ms]) => `| ${STAGES[name].label} | ${fmtMs(ms)} (${Math.round((ms / m.total) * 100)}%) |`),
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

    const pct = (ms, m) => (ms == null || !m.total ? 0 : Math.round((ms / m.total) * 100))
    const level = (total) => (total == null ? 'wait' : total < 1000 ? 'good' : total < 3000 ? 'ok' : 'bad')
    const LEVELS = { good: 'Fast', ok: 'OK', bad: 'Slow', wait: 'Measuring' }

    // One measurement (the page load or a Livewire update): the total, a bar of the stages, and a
    // row per stage that opens what was measured and how to fix it.
    function measurement(m, id, dark) {
        const c = m.counts
        const stages = stagesOf(m)
        const biggest = biggestStage(m)
        const color = (name) => STAGES[name].color[dark ? 1 : 0]
        const label = (name) => (name === 'Parse, style, layout' && m.js == null ? 'Browser' : STAGES[name].label)
        const isOpen = (name) => state.expanded[`${id}:${name}`] ?? (id === 'load' && name === biggest)

        let html = '<div class="bar" role="img" aria-label="The stages of the wait, in order">'
        html += stages.filter(([, ms]) => ms > 0).map(([name, ms]) =>
            `<button class="seg" data-stage="${esc(`${id}:${name}`)}" style="flex-grow:${Math.max(ms, m.total / 200)};background:${color(name)}" title="${esc(label(name))}: ${fmtMs(ms)} (${pct(ms, m)}%)" aria-label="${esc(label(name))}: ${fmtMs(ms)}"></button>`).join('')
        html += '</div><div class="stages">'
        for (const [name, ms] of stages) {
            const open = isOpen(name)
            html += `<button class="stage${open ? ' open' : ''}" data-stage="${esc(`${id}:${name}`)}" aria-expanded="${open}">`
                + `<i style="background:${color(name)}"></i><span class="name">${esc(label(name))}${name === biggest ? ' <em>biggest</em>' : ''}</span>`
                + `<span class="track"><span style="width:${pct(ms, m)}%;background:${color(name)}"></span></span>`
                + `<span class="time">${fmtMs(ms)}</span><span class="share">${pct(ms, m)}%</span><span class="chev" aria-hidden="true">${open ? '−' : '+'}</span></button>`
            if (open) {
                const facts = evidence(name, m, c)
                const tips = fixes(name, m, c)
                html += `<div class="detail"><p class="what">${esc(STAGES[name].what)}</p>`
                if (facts.length) {
                    html += `<table>${facts.map(([k, v]) => `<tr><th>${k}</th><td>${v}</td></tr>`).join('')}</table>`
                }
                if (tips.length) {
                    html += `<h5>${ms / m.total >= 0.2 && m.total >= 1000 ? 'How to fix it' : 'If this stage gets slow'}</h5><ul>${tips.join('')}</ul>`
                }
                if (settings.guideUrl) {
                    html += `<a class="guide" href="${esc(settings.guideUrl)}/${STAGES[name].slug}?utm_source=filament-performance-profiler&utm_medium=package" target="_blank" rel="noopener">Guide: fix a slow ${esc(label(name))} stage →</a>`
                }
                html += '</div>'
            }
        }
        html += '</div>'
        html += notes(m, c).map((n) => `<p class="note">${n}</p>`).join('')

        return html
    }

    function summary(m) {
        const c = m.counts
        const parts = [
            c.rows ? `${fmtInt(c.rows)}${c.virtual ? ` of ${fmtInt(c.total)}` : ''} rows` : null,
            c.fields ? `${fmtInt(c.fields)} form fields` : null,
            c.widgets ? `${fmtInt(c.widgets)} widgets` : null,
            `${fmtInt(c.elements)} elements`,
            `${fmtInt(c.components)} Alpine components`,
            m.bytes ? `${fmtBytes(m.bytes)} of HTML` : null,
        ]

        return parts.filter(Boolean).join(' · ')
    }

    function render() {
        const m = state.load
        const latest = state.updates[0] || m
        const total = latest ? latest.total : null
        const dark = document.documentElement.classList.contains('dark')
        const label = total == null ? 'Profiling…' : `${fmtMs(total)}${latest.counts.rows ? ` · ${fmtInt(latest.counts.rows)} rows` : ''}`
        const scroll = root.querySelector('.panel')?.scrollTop || 0
        let panel = ''
        if (state.open) {
            panel = '<div class="panel" role="dialog" aria-label="Filament Performance Profiler"><header><b>Filament Performance Profiler</b><span><button data-copy>Copy as Markdown</button> <button data-close aria-label="Close">Close</button></span></header>'
            if (m) {
                panel += `<div class="hero"><span class="total">${fmtMs(m.total)}</span><span class="chip ${level(m.total)}">${LEVELS[level(m.total)]}</span>`
                    + `<span class="kind">Page load${state.navigated ? ' (first page; counts are current)' : ''}</span></div>`
                    + `<p class="summary">${esc(summary(m))}</p>${measurement(m, 'load', dark)}`
            } else {
                panel += '<p class="note">Measuring the page load…</p>'
            }
            state.updates.forEach((u, i) => {
                const open = state.expanded[`update:${i}`] ?? false
                panel += `<button class="update${open ? ' open' : ''}" data-stage="update:${i}" aria-expanded="${open}">`
                    + `<span class="name">Livewire update <span class="dim">${u.at.toLocaleTimeString()}</span></span>`
                    + `<span class="time">${fmtMs(u.total)}</span><span class="chip ${level(u.total)}">${LEVELS[level(u.total)]}</span><span class="chev" aria-hidden="true">${open ? '−' : '+'}</span></button>`
                if (open) {
                    panel += measurement(u, `u${i}`, dark)
                }
            })
            panel += '</div>'
        }
        root.innerHTML = `<style>
            :host { all: initial; }
            * { box-sizing: border-box; font-family: ui-sans-serif, system-ui, sans-serif; }
            .wrap { --bg: #ffffff; --fg: #111827; --muted: #6b7280; --line: #e5e7eb; --soft: #f3f4f6; --code: #b45309; --link: #6d28d9;
                position: fixed; right: 16px; bottom: 16px; z-index: 2147483000; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
            .wrap.dark { --bg: #111827; --fg: #e5e7eb; --muted: #9ca3af; --line: #253044; --soft: #1f2937; --code: #fcd34d; --link: #67e8f9; }
            button { font: inherit; color: inherit; background: none; border: 0; padding: 0; cursor: pointer; text-align: left; }
            button:focus-visible, a:focus-visible { outline: 2px solid var(--link); outline-offset: 1px; }
            .badge { border-radius: 999px; padding: 6px 12px; font-size: 12px; font-weight: 600; color: #fff; box-shadow: 0 2px 8px rgb(0 0 0 / .25); }
            .good { background: #15803d; } .ok { background: #b45309; } .bad { background: #b91c1c; } .wait { background: #374151; }
            .panel { width: min(460px, calc(100vw - 32px)); max-height: min(80vh, 760px); overflow: auto; background: var(--bg); color: var(--fg);
                border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px 16px; font-size: 12.5px; line-height: 1.5; box-shadow: 0 12px 36px rgb(0 0 0 / .3); }
            header { display: flex; justify-content: space-between; align-items: center; font-size: 13px; }
            header button { background: var(--soft); border-radius: 6px; padding: 3px 8px; font-size: 11px; }
            .hero { display: flex; align-items: center; gap: 10px; margin-top: 14px; }
            .total { font-size: 30px; font-weight: 700; letter-spacing: -.02em; line-height: 1; font-variant-numeric: tabular-nums; }
            .chip { border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 600; color: #fff; }
            .kind, .summary, .dim { color: var(--muted); }
            .kind { margin-left: auto; }
            .summary { margin: 6px 0 0; }
            .bar { display: flex; gap: 2px; height: 12px; margin: 14px 0 6px; }
            .seg { min-width: 3px; flex-basis: 0; border-radius: 3px; }
            .stage, .update { display: grid; grid-template-columns: 10px 1fr 84px 58px 38px 14px; align-items: center; gap: 8px; width: 100%; padding: 7px 6px; border-radius: 6px; }
            .update { grid-template-columns: 1fr auto auto 14px; margin-top: 10px; border-top: 1px solid var(--line); border-radius: 0; padding: 12px 6px 6px; }
            .stage:hover, .stage.open { background: var(--soft); }
            .stage i { width: 10px; height: 10px; border-radius: 3px; }
            .name { font-weight: 600; }
            .name em { margin-left: 6px; font-style: normal; font-weight: 600; font-size: 10.5px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
            .track { height: 6px; border-radius: 3px; background: var(--soft); overflow: hidden; }
            .stage:hover .track, .stage.open .track { background: var(--line); }
            .track span { display: block; height: 100%; border-radius: 0 3px 3px 0; min-width: 2px; }
            .time, .share { text-align: right; font-variant-numeric: tabular-nums; }
            .share, .chev { color: var(--muted); }
            .chev { text-align: center; }
            .detail { margin: 2px 0 8px 6px; padding: 4px 0 4px 16px; border-left: 2px solid var(--line); }
            .what { margin: 4px 0 6px; color: var(--muted); }
            h5 { margin: 10px 0 4px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
            table { width: 100%; border-collapse: collapse; }
            th { text-align: left; font-weight: 400; color: var(--muted); padding: 1px 12px 1px 0; vertical-align: top; white-space: nowrap; }
            td { text-align: right; padding: 1px 0; }
            ul { margin: 0; padding: 0; list-style: none; }
            li { margin: 0 0 7px; padding-left: 14px; position: relative; }
            li::before { content: '→'; position: absolute; left: 0; color: var(--muted); }
            p { margin: 8px 0 0; }
            .note { padding: 0 6px; }
            code { font-family: ui-monospace, monospace; font-size: 11px; color: var(--code); word-break: break-word; }
            a { color: var(--link); }
            .guide { display: inline-block; margin-top: 2px; font-weight: 600; text-decoration: none; }
            .guide:hover { text-decoration: underline; }
        </style><div class="wrap${dark ? ' dark' : ''}">${panel}<button class="badge ${level(total)}" data-toggle title="Filament Performance Profiler" aria-expanded="${state.open}">⏱ ${esc(label)}</button></div>`
        const next = root.querySelector('.panel')
        if (next) {
            next.scrollTop = scroll
        }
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
        if (target.hasAttribute('data-stage')) {
            const key = target.getAttribute('data-stage')
            state.expanded[key] = target.classList.contains('seg') ? true : target.getAttribute('aria-expanded') !== 'true'
            render()
        }
        if (target.hasAttribute('data-copy')) {
            navigator.clipboard?.writeText(markdown()).then(() => {
                target.textContent = 'Copied'
                setTimeout(render, 1200)
            })
        }
    })
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && state.open) {
            state.open = false
            localStorage.setItem('filament-performance-profiler.open', '0')
            render()
        }
    })
    // Follow the panel's light and dark mode.
    new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })

    render()
    const start = () => whenQuiet(measureLoad, 0)
    document.readyState === 'complete' ? start() : addEventListener('load', start, { once: true })
})()
</script>
