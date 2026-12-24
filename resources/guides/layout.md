# Fix guide: Style and layout

This stage is the browser parsing the HTML, then styling and laying out every element. Every element in the page counts, on screen or not.

## Confirm

- `page.elements`: the elements in the page. Under a few thousand is light. Tens of thousands is slow in every browser.
- `page.elements_per_row` and `page.columns`: what one row costs, and which column adds the most.
- `page.rows_on_screen` against `page.rows`: how much of the page nobody sees.

## `heavy-rows`

One row of our test table (7 columns, a checkbox and a group of three row actions) is 45 elements. At 1,000 rows that is 45,000 elements and 0.7 s of style and layout.

1. **Look at the biggest column first** (`page.columns`). In our test table the three row actions are 20 of the 45 elements.
2. **Plain text is cheapest.** A badge, an icon, a tooltip, a description line under the text and a copy button each add several elements, in every row. Keep them where they carry meaning.
3. **Fewer row actions**, or move rare ones to the record page.
4. **Remove the bulk-select checkbox** on tables with no bulk actions: a table without bulk actions renders no checkbox column.
5. **Hide columns few people read**: `->toggleable(isToggledHiddenByDefault: true)`.

## `many-rows`

Elements are rows times elements per row. Offer small page sizes: `$table->paginated([25, 50, 100])`. If people need all rows on one page, see `many-rows` in the JavaScript guide (virtual rows).

## Forms and dashboards

- Tabs keep every field in the page. A wizard, a modal, or a second page do not.
- A long repeater multiplies the elements of its fields by its items. Collapse it or paginate it.
- Each chart and table widget is many elements. Show fewer at once.

## Do not

- Do not hide rows with CSS (`display: none`) to speed the page up. The elements are still parsed and styled.
- Do not expect `content-visibility: auto` on rows to fix a large table: the HTML is still downloaded and parsed, and Alpine still starts every row.
