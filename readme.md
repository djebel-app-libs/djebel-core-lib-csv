# djebel-core-lib-csv

Assoc-row CSV reading and writing. **The data carries the schema**: each row is an
associative array and its KEYS are the header, so callers don't pass column names.
Appended rows align themselves to the on-disk header; every write holds `LOCK_EX`.

Class: `Dj_App_Core_Lib_Csv`, a singleton (`Dj_App_Core_Lib_Csv::getInstance()`) ·
lib id: `djebel-core-lib-csv` · min PHP: 7.4

Dependencies: `Dj_App_File_Util`, `Dj_App_String_Util`, `Dj_App_Result`,
`Dj_App_Exception`. Failures are recorded with `Dj_App_Result::populate()`, so the lib needs a
djebel-app that has that method; on an older one the call does nothing and a failure loses its
message and code.

## Install

Add as a submodule under the app's private lib dir:

```bash
git submodule add git@github.com:djebel-app-libs/djebel-core-lib-csv.git \
    .ht_djebel/app/lib/djebel-core-lib-csv
```

Then enable lib loading in `.ht_djebel/conf/app.ini`:

```ini
[app]
load_libs = 1
```

## Usage

```php
$load_res_obj = Dj_App_Lib::loadLib('djebel-core-lib-csv');

if (empty($load_res_obj->loaded)) {
    // the lib is not installed in this app
}

$csv_obj = Dj_App_Core_Lib_Csv::getInstance();

$rows = [
    [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ],
];

$write_res_obj = $csv_obj->write($csv_file, $rows);

if ($write_res_obj->isError()) {
    // $write_res_obj->code() names the step that refused: app.core.lib.csv.write.*
}

$read_res_obj = $csv_obj->read($csv_file);

if ($read_res_obj->isError()) {
    // $read_res_obj->code() names the step that refused: app.core.lib.csv.read.*
}

$read_rows = $read_res_obj->records;
// [ [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ], ]
```

## API

### `write($csv_file, $rows, $extra_opts = [])`

Appends associative rows; answers a `Dj_App_Result`. Header source, in order:
an explicit `$extra_opts['columns']`; else an existing file's own on-disk header;
else the first row's keys. Every row is aligned to that header — a missing key is
written empty, an extra key is dropped, key order never matters.

| `$extra_opts` key | default | meaning |
|---|---|---|
| `append` | `1` | `0` overwrites the file from scratch. |
| `columns` | from the data | Explicit header; also lets empty `$rows` write a header-only file. |
| `formula_safe_keys` | none | The columns whose cells are escaped as text (see `putRow()`). |
| `bom` | `0` | `1` starts a file this call begins with `UTF8_BOM`, so Excel reads it as UTF-8. |

The target directory is created when missing. No rows AND no columns answers an
error Result without touching the disk. An existing file's header is read without a leading
`UTF8_BOM`, so appended rows line up under its real first column.

A failed write's code names the step: `app.core.lib.csv.write.` followed by
`nothing_to_write`, `mkdir_failed`, `open_failed`, `lock_failed`, `no_columns` (no explicit
columns and no header to take them from, so nothing is written), `bom_failed`, `header_failed`,
`row_failed` or `close_failed` (a close that failed after the rows were written, so the last of
them may not be on disk).

### `read($file)`

The inverse: reads a whole CSV into assoc rows keyed by its header row, every cell
trimmed, a short row filled with `''`, and a leading `UTF8_BOM` kept out of the first
column's name. Accepts a file (read row by row under a
shared lock, so memory holds the rows and never a second copy of the file) or an
already-open stream (borrowed — left open). Answers a `Dj_App_Result` with the rows in
`->records`: `[]` for a file that holds no more than its header, and `[]` on any failure,
so a short read is never taken for a whole file.

A failed read's code names the step: `app.core.lib.csv.read.` followed by `not_found`,
`open_failed`, `lock_failed` or `read_failed` (the read stopped before the end of the file).

### `putRow($handle, $row, $extra_opts = [])` / `getRow($handle, $length = 0)`

Single-row `fputcsv`/`fgetcsv` wrappers with the lib's separators
(`,` / `"` / empty escape — pure RFC-4180 quoting, no PHP 8.4 deprecation).
`getRow()` skips blank lines, so neither `read()` nor an append reads one as a row
or as the header; it answers `false` at the end of the file and on a read error.

`putRow()`'s `formula_safe_keys` names the row keys (column positions for a list row) whose
cells are text a person typed: one starting with `=`, `+`, `-`, `@`, a tab or a carriage return
(`FORMULA_PREFIXES`) is written with a leading `'`, so Excel, LibreOffice and Google Sheets show
it instead of running it. Opt-in: a CSV that code reads back keeps the `'` in its value, and a
number such as `-12.50` would stop being one.

```php
$csv_obj->putRow($fp, $cells, [ 'formula_safe_keys' => [ 'title', 'notes', ], ]);
```

`removeBom($row)` answers a header row without the `UTF8_BOM` a file made for Excel starts with.

## Tests

djebel-app's one test runner loads the framework and this lib, so the test files load
nothing themselves. From the djebel-app checkout:

```bash
php tools/testing/run.php /location/of/djebel-core-lib-csv
```

## Overriding

The class is declared behind a `class_exists()` guard, so an app that defines its
own `Dj_App_Core_Lib_Csv` before the lib loads keeps its version.

## License

GPL-2.0
