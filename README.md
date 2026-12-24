# Filament Performance Profiler

Find out why a Filament page is slow. Install it, reload the page, and a badge in the corner shows the wait split
into five stages: SQL, PHP, download, JavaScript, and style and layout. Click a stage to see what was measured and
how to fix it. It also times every Livewire update (sorting, filtering, paging, saving) and finds N+1 queries, with
the relation and the line of your code that runs them.

It works on every panel page: tables, forms, dashboards and custom pages. The advice changes with the page: a table,
a form and a dashboard have different fixes. Filament 4 and 5.

![The profiler on a native Filament table with 1,000 rows: the total, a bar of the stages, and the JavaScript stage open with its fixes](art/native.png)

**[Try it on a live panel](https://demo.fasttables.com/performance/1000-rows?native=1)**: the profiler runs on the
Fast Tables demo. Open the 1,000-row table and read the badge in the corner. No install needed.

```bash
composer require --dev fasttables/filament-performance-profiler
```

That's all. It runs only when `APP_ENV=local`, on every Filament panel. No plugin to register, no config to publish.

## What it shows

| Line | What it measures |
|---|---|
| **Ready after** | From the request until the page is parsed, its scripts ran and the browser is quiet |
| **Server** | Request to first byte. Split into **SQL** (all queries, with the count) and **PHP** (the rest of the request) |
| **Download** | The HTML, with its size |
| **Assets** | Waiting for CSS, JavaScript and fonts the page needs |
| **JavaScript** | Script time, mostly Livewire and Alpine starting components (Chrome and Edge) |
| **Parse, style, layout** | The browser building the page |
| **Rows, form fields, widgets** | What the page is made of, with the number of polling components |
| **DOM elements, Alpine components** | Counted in the page, with the count per table row |
| **One row, by column** | The elements and Alpine components each column adds to one row, biggest first |

### Open a stage

The biggest stage is marked and open when the page takes more than a second. Each stage opens to show:

- **What was measured**: the query count, the size of the HTML and whether it was compressed, the Alpine components
  per row, the scripts that ran longest, the elements each column adds to a row.
- **How to fix it**: short steps with the code to use. They depend on what the page is made of and on the numbers.
- **A guide link** to a longer article about that stage.

Stages that are a small share of the wait (network time, waiting for assets) only show when they matter.

### N+1 queries

The query that ran most often is shown when it ran 10 or more times in one request. When a lazy-loaded relation
caused it, the SQL stage names the model, the relation and the line of your code, and shows the fix:

> **Possible N+1:** `1000x select * from 'suppliers' where 'suppliers'.'id' = ? limit 1`. Each Product loads its
> `supplier` relation with a query of its own, from `app/Filament/Resources/ProductResource.php:55`. Load them all
> in one query: `->with('supplier')`.

**Copy as Markdown** copies the numbers as a table, for an issue, a pull request or a forum post.

## How it works

- A middleware adds a [`Server-Timing`](https://developer.mozilla.org/docs/Web/HTTP/Headers/Server-Timing) header to
  every response: Laravel boot time, query count and time, total PHP time, and the most repeated query with its
  relation and source line. Browser DevTools show it in the Network panel too.
- A small script, added to every panel page with a render hook, reads the browser's own timings: navigation and
  resource timing, the `Server-Timing` values, and long animation frames for script time. It hooks into Livewire's
  requests to time each update.
- The badge lives in a shadow root and uses no Alpine, so it doesn't change the numbers it reports.

## Configuration

Everything works without configuration. To change a setting, publish the config file:

```bash
php artisan vendor:publish --tag=filament-performance-profiler-config
```

| Key | Default | |
|---|---|---|
| `enabled` | `env('FILAMENT_PROFILER_ENABLED')` | Empty: on only when `APP_ENV=local`. `true` turns it on elsewhere, for example on a staging server. `false` hides it. |
| `show_queries` | `env('FILAMENT_PROFILER_SHOW_QUERIES', true)` | `false` leaves the repeated query, its relation and source line out of the header. For a server other people can reach. |
| `row_selector` | `.fi-ta-row` | The element of one table row |
| `repeated_query_threshold` | `10` | How often one query must run to be reported |
| `many_rows`, `slow_browser_ms` | `300`, `3000` | When the fixes mention virtual rows |
| `suggest_virtual_rows` | `true` | Mention virtual rows (see below) when the rows are the problem |
| `guide_url` | `https://fasttables.com/profiler/fix` | Where the guide link of each stage goes (plus `/sql`, `/php`, `/download`, `/javascript`, `/layout`). Use your own documentation, or `null` to hide the links. |
| `store` | `env('FILAMENT_PROFILER_STORE')` | Empty: measurements are stored only when `APP_ENV=local`. See "For AI coding agents". |
| `store_limit` | `100` | How many measurements to keep |
| `slow_query_ms` | `100` | A query at least this slow is stored with the line of app code it came from |

## For AI coding agents

Three of the five stages happen in the browser, so an agent cannot measure a page from the command line. The badge
does the measuring; the agent reads the result. On a local environment (`APP_ENV=local`) the profiler keeps the last
100 measurements in `storage/app/filament-performance-profiler`.

```bash
php artisan filament-profiler:list                 # what is stored
php artisan filament-profiler:show                 # the latest page load, with findings
php artisan filament-profiler:show --url=/admin/orders --json
php artisan filament-profiler:compare              # the last two loads of the latest page
php artisan filament-profiler:compare id1,id2,id3 id4,id5,id6   # medians, before and after
php artisan filament-profiler:guide sql            # the fix guide for a stage
php artisan filament-profiler:clear
```

A measurement names its biggest stage and lists findings with stable codes (`n-plus-one`, `slow-query`, `many-rows`,
`components-per-row`, ...). Each code is a heading in the fix guide of its stage. The guides are in the package, so
they match the installed version and need no network.

### Laravel Boost

With [Laravel Boost](https://github.com/laravel/boost), run `php artisan boost:install` (or `boost:update`). Boost
picks up this package's guideline and its `filament-performance-profiling` skill: the agent then reads the measurement
before it changes code, fixes the biggest stage, and reports a speed-up only from a comparison.

### MCP server

With [laravel/mcp](https://github.com/laravel/mcp) 1.4 or later installed, the package registers a local server with
four read-only tools: `get-measurement`, `list-measurements`, `compare-measurements` and `get-fix-guide`.

```json
{
    "mcpServers": {
        "filament-profiler": {
            "command": "php",
            "args": ["artisan", "mcp:start", "filament-profiler"]
        }
    }
}
```

### What is stored

Timings, counts, column labels, script file names and the page address, sent by the badge to a same-origin route.
The slowest and the repeated SQL statements come from the server as Laravel logs them (`?` in place of bound
values), and only when
`show_queries` is on. Set `FILAMENT_PROFILER_STORE=false` to store nothing, or `true` to store outside a local
environment. Do not turn it on for a server other people can reach.

## Notes

- Script time needs the Long Animation Frames API, so Chrome or Edge. Other browsers show the browser time as one line.
- `php artisan serve` handles one request at a time. A page that waits on a slow request shows a large **Assets**
  line. Set `PHP_CLI_SERVER_WORKERS=4`, or use a real local server, before you read the numbers.
- Don't turn it on in production: the header shows the most repeated query and the file that runs it. On a server
  other people can reach, such as a demo, set `FILAMENT_PROFILER_SHOW_QUERIES=false` as well.

## Many rows on one page?

When the rows are the cause of the wait, fewer rows per page is the free fix. If users need all the rows on
one page, [Fast Tables](https://fasttables.com/?utm_source=filament-performance-profiler&utm_medium=readme) (a paid plugin by the
same author) keeps only the rows near the screen in the page: add `->fast()` to the table. Set
`suggest_virtual_rows` to `false` to remove this hint from the fixes.

The same 1,000 rows with `->fast()`, measured by the profiler on the [live demo](https://demo.fasttables.com/performance/1000-rows):

![The profiler on the same table with virtual rows: rated fast, with 15 of 1,000 rows in the page](art/fast.png)

## Development

```bash
composer install
composer test      # Pest
composer analyse   # PHPStan
composer serve     # a panel with a 1,000-row products table at /admin/products (demo@example.com / password)
```

## License

MIT. See [LICENSE.md](LICENSE.md).
