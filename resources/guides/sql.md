# Fix guide: SQL

The SQL stage is the time of all database queries of the request.

Fix it when SQL is the biggest stage, or when a finding below is reported. If SQL is under 10% of the wait, a perfect database changes almost nothing: go to the biggest stage.

## Confirm

- `queries` close to (or above) `rows`: one query for each row, an N+1 problem.
- `server.repeated`: the same statement many times, with the relation and the line of app code.
- `server.slowest`: one statement takes most of the SQL time. That is a missing index or a count, not an N+1.
- Few queries, all fast, but SQL is still large: the database is far away (network), or the connection is slow to open.

## `n-plus-one`

A relation is loaded once per row. Filament eager loads a relation that a column names with dot notation (`TextColumn::make('customer.name')`). It cannot see a relation that you read inside a closure, an accessor, a policy or a Blade view.

Typical causes, most frequent first:

1. A column closure reads a relation: `->formatStateUsing(fn ($record) => $record->customer->name)`, `->getStateUsing()`, `->description()`, `->color()`, `->icon()`, `->url()`.
2. A row action's `->visible()`, `->hidden()`, `->disabled()` or `->authorize()` reads a relation, or the policy does.
3. A model accessor or `$appends` attribute reads a relation.
4. A count or sum per row: `$record->items->count()` or `$record->items()->count()`.

Fix: load the relation with the table's query.

```php
use Illuminate\Database\Eloquent\Builder;

$table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'items']));
```

For a number per row, let the database count. Use an aggregate column, or `withCount()` in the query:

```php
TextColumn::make('items_count')->counts('items');
TextColumn::make('items_sum_quantity')->sum('items', 'quantity');
```

In a resource, the same `with()` can go in `getEloquentQuery()`, which also covers the edit and view pages.

Find the ones you did not notice: add `Model::preventLazyLoading(! app()->isProduction());` to a service provider's `boot()`. Every lazy load then throws an exception in development.

Check: `queries` should drop to a number that does not grow with `rows`.

## `slow-query`

One statement is slow. Take the SQL from `server.slowest`, run it with `EXPLAIN` (replace each `?` with a value) and look for a full table scan.

1. **Index what the table sorts, filters and searches on**: the default sort column, each filter column, each `searchable()` column, and the foreign keys of joined relations. A filter plus a sort often needs one index on both columns, with the filter column first.
2. **The count.** Normal pagination runs `select count(*)` over the whole filtered table to draw the page numbers. On millions of rows it can take longer than the page of data:

```php
use Filament\Tables\Enums\PaginationMode;

$table->paginationMode(PaginationMode::Simple); // or PaginationMode::Cursor
```

3. **Search.** A search runs `LIKE '%term%'` on every searchable column, and by default once for each word. A leading `%` cannot use a normal index. Keep the list of searchable columns short, search whole phrases with `$table->splitSearchTerms(false)`, and search only when the user leaves the field with `$table->searchOnBlur()`.
4. **Searchable or sortable relation columns** join or sub-select the relation. Index the foreign key and the searched column.
5. **`select *` with large columns** (JSON, long text) that the table does not show: select only the needed columns in `modifyQueryUsing()`.

Check: the statement's `ms` in `server.slowest`.

## Widgets and dashboards

Each stat or chart is one or more queries on every page view, and again on every poll.

- Cache numbers that change slowly: `Cache::remember('stats.orders', 60, fn () => ...)`.
- Combine several counts over the same table into one query with conditional sums.
- See `polling` in the PHP guide.

## Do not

- Do not add an index without `EXPLAIN` showing a scan. Indexes slow down writes.
- Do not cache a table's rows to hide a slow query. Fix the query.
- Do not turn off pagination to "save the count". More rows cost more in every later stage.
