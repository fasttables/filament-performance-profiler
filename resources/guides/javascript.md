# Fix guide: JavaScript

The JavaScript stage is the time scripts run before the page responds. On a Filament page that is mostly Livewire and Alpine starting every component in the page, on one thread. A server-side debug bar cannot see this stage: it starts after the server has answered.

It is measured from long animation frames, which Chrome and Edge report. In Firefox and Safari the time is counted under Style and layout.

## Confirm

- `page.components`: the Alpine components in the page. `page.components_per_row`: how many one table row starts.
- `longest_scripts`: which script files took the time. `livewire.js` (it contains Alpine) is the usual one. A different file points at your own script or a plugin.
- The growth with rows. In our test table, 25 rows took 0.05 s of JavaScript, 100 rows 0.13 s, 500 rows 0.8 s and 1,000 rows 2.2 s. From 100 to 1,000 rows the rows grow 10 times and the JavaScript 17 times.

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

What adds a component to a row: an `ActionGroup` dropdown, a copyable column (`->copyable()`), a tooltip, a toggle, select or text-input column, and some plugin columns. `page.columns` shows the components each column adds.

What we measured at 1,000 rows (whole wait, then the JavaScript stage). Start: 4.2 s, 2.2 s of JavaScript.

| Change | Wait | JavaScript |
| --- | --- | --- |
| No row actions | 2.1 s | 0.9 s |
| One plain action, not three in a group | 2.7 s | 1.2 s |
| Three plain actions, not a group | 4.0 s | 2.0 s |
| Three of seven columns hidden | 3.5 s | 2.0 s |
| No `->copyable()` | 4.0 s | 2.1 s |
| No `->badge()` | 4.2 s | 2.2 s |

So, in this order:

1. **Row actions are the largest cost.** The number of actions in a row counts, not the dropdown: three plain actions cost the same as a group of three. Keep the one action people use in the row. Put the others on the record page, or make them bulk actions.
2. **Hide columns few people read**: `->toggleable(isToggledHiddenByDefault: true)`.
3. **`->copyable()`, tooltips and badges are small.** Remove them where nobody uses them, but do not expect more than a few percent.
4. Editable columns (`ToggleColumn`, `SelectColumn`, `TextInputColumn`) put a form control and a component in every row. Use them on small tables, or edit in a modal. (Not measured in our test table.)

## `heavy-form`

Every select, date picker, rich editor, file upload and repeater item starts its own Alpine component.

- In our test form of 60 fields, 18 selects and 18 date pickers with `->native(false)` took 0.30 s to load (0.16 s of JavaScript, 2,784 elements). The same form with native controls took 0.10 s (0.03 s of JavaScript, 912 elements).
- A select is a plain `<select>` by default. `->searchable()`, `->multiple()` or `->native(false)` turn it into an Alpine component. Use those only where the list is long enough to need a search. The same holds for `->native(false)` date pickers.
- Collapse long repeaters, or edit their items in a modal.
- Move rarely used fields to a modal action or a second page. A wizard renders one step at a time; tabs keep every field in the page.

## Widgets

Charts are the heavy ones. Lazy loading is the default for widgets: keep it, so each widget renders in its own request and the page responds first.

## Where the numbers come from

The numbers in this guide are from one test table: 7 columns (one copyable, one badge), a group of three row actions, Filament 5.12, PHP 8.5, an Apple M2 Pro, Chrome. Each is the median of three loads. Your numbers will differ. The proportions are what to expect.

## Do not

- Do not defer or remove Livewire's or Filament's own scripts. The page needs them.
- Do not conclude from a development machine alone: a fast laptop hides this stage, a slow one doubles it. Compare before and after on the same machine.
