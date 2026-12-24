# Fix guide: Download

The Download stage is the HTML on its way to the browser. It depends on the size of the HTML and on the connection.

On a local machine the connection is not the limit, so a long download there means the HTML is very large. On a remote server the same HTML takes longer.

## Confirm

- `html.bytes`: the size of the HTML. Above 1 MB is large. Our test table is 0.4 MB at 25 rows, 1.2 MB at 100 rows and 10 MB at 1,000 rows.
- `html.compressed`: false means the server sent it without gzip or Brotli.
- Bytes for each row (`html.bytes / rows`). In our test table (7 columns, a checkbox, three row actions) one row is about 10 KB. The three row actions are half of that.

## `uncompressed-html`

Table HTML repeats itself, so it compresses to a small fraction. Our 10 MB page of 1,000 rows is 217 KB with gzip and 109 KB with Brotli. The 1.2 MB page of 100 rows is 47 KB with gzip. Turn compression on in the web server for `text/html` (and JSON, for Livewire updates).

Nginx:

```nginx
gzip on;
gzip_types text/html text/css application/json application/javascript;
gzip_min_length 1024;
```

`php artisan serve` and some local servers do not compress. That is normal in development: check the staging or production server before you act on this finding.

Compression makes the transfer smaller. The browser still has to parse the full HTML, so it does not help the JavaScript and layout stages.

## `large-html`

The size is rows times the HTML of one row.

1. **Fewer rows per page**: `$table->paginated([25, 50, 100])`. Half the rows is half the HTML.
2. **Lighter rows.** `page.columns` lists the elements each column adds to one row, the biggest first. Usual causes: row actions (each action is a button with an icon and its own markup; without them our 1,000-row page is 4.8 MB, not 10 MB), badges, icons, tooltips, and the bulk-select checkbox.
3. **Fewer columns**: `->toggleable(isToggledHiddenByDefault: true)` for columns few people read.
4. **Lazy loading does not make it smaller.** `$table->lazyLoaded()` (named `deferLoading()` in older versions) shows the page first and loads the table in a second request. The page appears sooner; the rows take the same time.

## `many-rows`

When people need hundreds or thousands of rows on one page (a pick list, a month of transactions, search with Ctrl+F), fewer rows per page is not an option. See `many-rows` in the JavaScript guide.

## Do not

- Do not minify the HTML with a middleware to save bytes. Compression already removes the repetition, and the middleware costs PHP time.
