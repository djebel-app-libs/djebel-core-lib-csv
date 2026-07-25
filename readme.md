# djebel-core-lib-csv

Assoc-row CSV reading and writing. **The data carries the schema**: each row is an
associative array and its KEYS are the header, so callers don't pass column names.
Appended rows align themselves to the on-disk header; every write holds `LOCK_EX`.

Class: `Dj_App_Core_Lib_Csv` (static methods) · lib id: `djebel-core-lib-csv` ·
min PHP: 7.4

Dependencies: `Dj_App_File_Util`, `Dj_App_String_Util`, `Dj_App_Result`,
`Dj_App_Exception` — the unit tests load those files plus `lib.php`, no web request
and no bootstrap.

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
Dj_App_Lib::loadLib('djebel-core-lib-csv');

$rows = [
    [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ],
];

$write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

if ($write_res->isError()) {
    // $write_res->msg says which step refused
}

$read_rows = Dj_App_Core_Lib_Csv::readCsv($csv_file);
// [ [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ], ]
```

## API

### `writeCsv($csv_file, $rows, $extra_opts = [])`

Appends associative rows; answers a `Dj_App_Result`. Header source, in order:
an explicit `$extra_opts['columns']`; else an existing file's own on-disk header;
else the first row's keys. Every row is aligned to that header — a missing key is
written empty, an extra key is dropped, key order never matters.

| `$extra_opts` key | default | meaning |
|---|---|---|
| `append` | `1` | `0` overwrites the file from scratch. |
| `columns` | from the data | Explicit header; also lets empty `$rows` write a header-only file. |

The target directory is created when missing. No rows AND no columns answers an
error Result without touching the disk.

### `readCsv($file)`

The inverse: reads a whole CSV into assoc rows keyed by its header row. Accepts a
file (pulled through `Dj_App_File_Util::read()`, the framework's flock'd reader)
or an already-open stream (borrowed — left open). `[]` when the file is missing
or has no header.

### `putCsvRow($handle, $row)` / `getCsvRow($handle, $length = 0)`

Single-row `fputcsv`/`fgetcsv` wrappers with the lib's separators
(`,` / `"` / empty escape — pure RFC-4180 quoting, no PHP 8.4 deprecation).

## Tests

`tests/bootstrap.php` locates djebel-app and reuses the CORE's own test bootstrap
(headless — every core lib loads, nothing serves), then loads this lib. Test files
hand-list nothing.

```bash
./vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Dj_App_Core_Lib_Csv_Test.php
```

## Overriding

The class is declared behind a `class_exists()` guard, so an app that defines its
own `Dj_App_Core_Lib_Csv` before the lib loads keeps its version.

## License

GPL-2.0
