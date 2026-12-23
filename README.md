# Filament Performance Profiler

Find out why a Filament page is slow. Install it, reload the page, and a badge in the corner shows the wait split
into SQL, PHP, download, assets, JavaScript and layout, with the rows, columns, form fields and Alpine components
that cause it. It also times every Livewire update (sorting, filtering, paging, saving) and finds N+1 queries, with
the relation and the line of your code that runs them.

It works on every panel page: tables, forms, dashboards and custom pages. Filament 4 and 5.

![The profiler on a native Filament table with 1,000 rows: ready after 11.3 seconds, 61% of it JavaScript](art/native.png)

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

Under the numbers, a short verdict names the biggest stage and what usually fixes it. The advice depends on the page:
a table, a form and a dashboard have different fixes.

### N+1 queries

The query that ran most often is shown when it ran 10 or more times in one request. When a lazy-loaded relation
caused it, the verdict names the model, the relation and the line of your code, and shows the fix:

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
| `many_rows`, `slow_browser_ms` | `300`, `3000` | When the verdict says the time grows with the rows |
| `suggest_virtual_rows` | `true` | Mention virtual rows (see below) when the rows are the problem |

## Notes

- Script time needs the Long Animation Frames API, so Chrome or Edge. Other browsers show the browser time as one line.
- `php artisan serve` handles one request at a time. A page that waits on a slow request shows a large **Assets**
  line. Set `PHP_CLI_SERVER_WORKERS=4`, or use a real local server, before you read the numbers.
- Don't turn it on in production: the header shows the most repeated query and the file that runs it. On a server
  other people can reach, such as a demo, set `FILAMENT_PROFILER_SHOW_QUERIES=false` as well.

## Many rows on one page?

When the verdict says the time grows with the rows, fewer rows per page is the free fix. If users need all the rows on
one page, [Fast Tables](https://fasttables.com/?utm_source=filament-performance-profiler&utm_medium=readme) (a paid plugin by the
same author) keeps only the rows near the screen in the page: add `->fast()` to the table. Set
`suggest_virtual_rows` to `false` to remove this hint from the verdict.

The same 1,000 rows with `->fast()`, measured by the profiler on the [live demo](https://demo.fasttables.com/performance/1000-rows):

![The profiler on the same table with virtual rows: ready after 358 ms, 13 of 1,000 rows in the page](art/fast.png)

## Development

```bash
composer install
composer test      # Pest
composer analyse   # PHPStan
composer serve     # a panel with a 1,000-row products table at /admin/products (demo@example.com / password)
```

## License

MIT. See [LICENSE.md](LICENSE.md).
