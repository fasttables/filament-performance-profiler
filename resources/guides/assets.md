# Fix guide: Assets

The Assets stage is the wait for the CSS, JavaScript and fonts that the page needs before it is ready. It is shown when it is 3% of the wait or more.

## Confirm

- Load the page twice. On the second load the assets should come from the browser cache and this stage should almost disappear.

## On a local machine

- With `php artisan serve`, asset requests wait for each other and for the page. Set `PHP_CLI_SERVER_WORKERS=4`, or use a real local server, before you read the numbers.
- With the Vite dev server running, modules load one by one. Measure with a production build (`npm run build`).

## On a server

- Run `php artisan filament:assets` in the deploy script, so the published assets match the installed Filament version.
- Serve `/css`, `/js`, `/fonts` and `/build` with a long cache lifetime. Filament and Vite add a version to the file address, so a long lifetime is safe.
- Turn on compression for CSS and JavaScript.
- Many plugins each add their own script and stylesheet. Remove plugins the panel does not use.
