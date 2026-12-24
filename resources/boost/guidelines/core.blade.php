## Filament Performance Profiler

This app has `fasttables/filament-performance-profiler`. A badge on every Filament panel page measures each page load in the developer's browser and splits it into stages: SQL, PHP, download, JavaScript, and style and layout. The last measurements are kept on disk.

- When the user says a Filament page, table, form or dashboard is slow, read the measurement before you read or change code: `php artisan filament-profiler:show --json` (the latest page load) or `--url=/admin/orders`.
- Fix the biggest stage first. A stage under 10% of the wait is not the problem, whatever the code looks like.
- After a change, ask the user to load the page again, then run `php artisan filament-profiler:compare`. Report a speed-up only with those numbers.
- Activate the `filament-performance-profiling` skill for the full workflow and the fix guides.
