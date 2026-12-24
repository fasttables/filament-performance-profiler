# Fix guide: JavaScript

The JavaScript stage is the time scripts run before the page responds. On a Filament page that is mostly Livewire and Alpine starting every component in the page, on one thread. A server-side debug bar cannot see this stage: it starts after the server has answered.

It is measured from long animation frames, which Chrome and Edge report. In Firefox and Safari the time is counted under Style and layout.

## Confirm

- `page.components`: the Alpine components in the page. `page.components_per_row`: how many one table row starts.
- `longest_scripts`: which script files took the time. `livewire.js` (it contains Alpine) is the usual one. A different file points at your own script or a plugin.
- The growth is not a straight line. In our test table, 100 rows took 0.18 s of JavaScript, 500 rows 2.4 s and 1,000 rows 8.9 s. Ten times the rows cost about fifty times the JavaScript.

## `many-rows`

Every row in the page is started, on screen or not.

1. **Offer small page sizes**, and "all" only on tables you know are small:

```php
$table->paginated([25, 50, 100])->defaultPaginationPageOption(25);
```

2. **If people need all the rows on one page**, keep the rows out of the page with virtual rows: only the rows near the screen exist in the page, and rows are added and removed as the user scrolls. Filament has no virtual rows of its own. Fast Tables (https://fasttables.com, a paid plugin by the author of this profiler) adds them to a Filament table with `->fast()`. Do not add it or any other package without asking the user.

Check: `page.rows` and `page.components` in the next measurement.

## `components-per-row`

Each interactive part of a row is an Alpine component that has to start. Multiplied by the rows, two components per row are 2,000 at 1,000 rows.

What adds a component to a row: a copyable column (`->copyable()`), a tooltip, a toggle, select or text-input column, an `ActionGroup` dropdown, and some plugin columns. `page.columns` shows the components each column adds.

- Remove `->copyable()` and tooltips from columns where few people use them.
- Put rare actions on the record page, not in every row. One or two plain actions in a row cost less than a dropdown group in every row.
- Editable columns (`ToggleColumn`, `SelectColumn`, `TextInputColumn`) are the most expensive. Use them on small tables, or edit in a modal.

## `heavy-form`

Every select, date picker, rich editor, file upload and repeater item starts its own Alpine component.

- A select is a plain `<select>` by default. `->searchable()`, `->multiple()` or `->native(false)` turn it into an Alpine component. Use those only where the list is long enough to need a search. The same holds for `->native(false)` date pickers.
- Collapse long repeaters, or edit their items in a modal.
- Move rarely used fields to a modal action or a second page. A wizard renders one step at a time; tabs keep every field in the page.

## Widgets

Charts are the heavy ones. Lazy loading is the default for widgets: keep it, so each widget renders in its own request and the page responds first.

## Do not

- Do not defer or remove Livewire's or Filament's own scripts. The page needs them.
- Do not conclude from a development machine alone: a fast laptop hides this stage, a slow one doubles it. Compare before and after on the same machine.
