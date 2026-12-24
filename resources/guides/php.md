# Fix guide: PHP

The PHP stage is Laravel, Livewire and Blade building the HTML, without the queries. The cost is per cell and per action, so it grows with rows times columns.

When the result says `server` and not `php` and `sql`, the response had no Server-Timing header (`no-server-timing`). A proxy, a CDN or a response cache removed it. Measure without it in front, or let it pass the header.

## Confirm

- `boot_ms`: time before the page starts to render. See `slow-boot`.
- `rows` times the number of columns: the cells rendered. In our test table (7 columns, three row actions), PHP took 0.06 s for 25 rows and 0.6 to 0.7 s for 1,000 rows.
- A fast page that becomes slow only for one resource: look at that resource's closures.

## `slow-boot`

Laravel is slow before your page runs. On a production or staging server:

```bash
php artisan optimize           # config, routes, events, views
php artisan filament:optimize  # Filament components and Blade icons
```

Put both in the deploy script. `filament:optimize` matters for tables: every action in every row renders an icon, and the icon cache removes a file lookup for each.

Check that OPcache is on. Without it PHP compiles every file on every request:

```bash
php -r "var_dump((bool) ini_get('opcache.enable'));"
```

On a development machine do not cache: new components and config changes are then not picked up. A slow boot in development is normal with Xdebug on (turn it off to measure) or with many service providers.

## An N+1 shows here too

A lazy-loaded relation costs a query and a model for each row. The query time is in the SQL stage, the rest is here. In our test table on MySQL, eager loading one relation took the PHP stage of a 1,000-row page from 1.7 s to 0.6 s. If `queries` is close to `rows`, fix that first: see `n-plus-one` in the SQL guide.

## Render less

1. **Update Filament.** v4.12.6 and v5.7.6 made tables and forms render much faster (the Filament team measured a 50-row table at about half the time). The releases are not breaking. Do this first.
2. **Fewer rows per page.** `$table->paginated([25, 50, 100])` and `->defaultPaginationPageOption(25)`. This helps every stage after PHP too.
3. **Hide columns few people read.** A hidden column is not rendered: `->toggleable(isToggledHiddenByDefault: true)`.
4. **Keep closures cheap.** `formatStateUsing()`, `visible()`, `color()`, `url()` and the like run for every row. No query, no HTTP call, no heavy computation inside. Compute once outside the closure and `use` it.
5. **Fewer row actions.** Each action is checked for visibility and authorisation, and rendered, in every row. Put rare actions on the record page. An `ActionGroup` does not make them cheaper: three actions in a group cost the same as three plain actions.
6. **Cheap policies.** A policy method that queries the database runs for each row and each action. Read from the already loaded record and the user only.
7. **Custom column views.** A Blade `@include` or component per cell is slower than a plain `TextColumn`. Use built-in columns where they fit.

## `polling`

Each polling component sends a request on a timer, and each request renders the component again.

- Table: `$table->poll(null)` or a longer interval such as `->poll('60s')`.
- Widget: `protected ?string $pollingInterval = null;` or a longer interval.

## Forms

- Select options: do not build thousands of options on every render. Use `->searchable()` with `->getSearchResultsUsing()`, and `->preload()` only for short lists.
- `->live()` re-renders the form on every change. Use `->live(onBlur: true)` or `->live(debounce: 500)` on text fields, and only on the fields that other fields depend on.
- Closures in `->options()`, `->visible()` and `->disabled()` run on every render. No queries inside, or cache the result for the request.

## Do not

- Do not cache the rendered table HTML. It breaks actions, selection and authorisation.
- Do not remove authorisation checks to save time. Make the policy cheap.
