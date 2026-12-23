# Changelog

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
