# Changelog

## 1.2.0 - 2026-12-24

- For AI coding agents: the badge stores each measurement on a local environment, so an agent can read what the
  browser measured.
- Artisan commands: `filament-profiler:list`, `show`, `compare`, `guide` and `clear`, each with `--json`.
- Findings with stable codes (`n-plus-one`, `slow-query`, `many-rows`, ...) and a fix guide for each stage, in the
  package. The guides give measured results of each fix.
- An MCP server (`php artisan mcp:start filament-profiler`, needs laravel/mcp 1.4 or later) with four read-only
  tools.
- A Laravel Boost guideline and skill.
- The five slowest queries of a request are stored, with the line of app code for slow ones (`slow_query_ms`).
- `store` (`FILAMENT_PROFILER_STORE`) and `store_limit`.

## 1.1.0 - 2026-12-23

- New panel: the total with a rating, one bar of the stages, and a row per stage. Click a stage to see what was
  measured, how to fix it, and a link to a guide. The biggest stage is open when the page takes more than a second.
- The panel follows the Filament panel's light and dark mode. Escape closes it.
- Download: reports whether the HTML was compressed, and the HTML per row.
- Network time (between the request and PHP, and back) is its own stage when it is 5% of the wait or more, so the
  shares add up on a remote server.
- `guide_url`: where the guide links go, or `null` to hide them.
- Fixed: the total row count of a table with virtual rows was wrong after scrolling.

## 1.0.0 - 2026-12-23

- First version: Server-Timing middleware (boot, SQL, PHP, repeated queries), badge on every Filament panel page with
  the page load and Livewire update timings, row, element and component counts, a verdict, and Copy as Markdown.
- Filament 4 and 5.
- N+1 queries name the lazy-loaded relation and the line of app code, with the fix.
- The cost of each table column in one row (elements and Alpine components).
- Advice for forms and dashboards, with counts of form fields, widgets and polling components.
- Column names for tables that keep their header in a table of its own, and for stacked-on-mobile tables.
- `show_queries` (`FILAMENT_PROFILER_SHOW_QUERIES`): leave the repeated query out of the header on a server other
  people can reach.
