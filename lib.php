<?php
/*
dj_lib_id: djebel-core-lib-csv
dj_lib_name: Djebel Core CSV
dj_version: 1.0.0
dj_description: Assoc-row CSV reading and writing — row KEYS carry the schema, appended rows align to the on-disk header, and every write holds LOCK_EX.
dj_min_php_ver: 7.4
*/

// Not a plugin — it registers no hooks. Depends on Dj_App_File_Util, Dj_App_String_Util,
// Dj_App_Result and Dj_App_Exception.
// A pre-defined / custom implementation wins: if the class already exists, don't redeclare.
if (class_exists('Dj_App_Core_Lib_Csv')) {
    return;
}

class Dj_App_Core_Lib_Csv
{
    const CSV_SEPARATOR = ',';
    const CSV_ENCLOSURE = '"';

    // Empty escape = pure RFC-4180 quoting and no PHP 8.4 escape-param deprecation.
    const CSV_ESCAPE = '';

    // The byte order mark Excel needs to read a CSV as UTF-8 rather than the system code page.
    const UTF8_BOM = "\xEF\xBB\xBF";

    // A text cell starting with one of these runs as a formula when the file is opened in a
    // spreadsheet (Excel, LibreOffice, Google Sheets).
    const FORMULA_PREFIXES = [ '=', '+', '-', '@', "\t", "\r", ];

    /**
     * The lib's one instance.
     * @return Dj_App_Core_Lib_Csv
     */
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    /**
     * Write a row to a CSV handle with the lib's separators. A cell under a key named in
     * formula_safe_keys that starts with one of FORMULA_PREFIXES is written with a leading
     * apostrophe, so a spreadsheet shows it as text instead of running it. Opt-in, for the
     * cells a person typed: a CSV that code reads back would keep the apostrophe in its value,
     * and a number such as -12.50 would stop being one.
     * @param resource $handle File handle from fopen
     * @param array $row
     * @param array $extra_opts formula_safe_keys: the row keys (column positions for a list
     *                          row) whose cells are escaped
     * @return int|false Bytes written, false on failure.
     */
    public function putRow($handle, $row, $extra_opts = [])
    {
        $cells = $row;
        $formula_safe_keys = empty($extra_opts['formula_safe_keys']) ? [] : $extra_opts['formula_safe_keys'];

        foreach ($formula_safe_keys as $cell_key) {
            // isset() on the first character: false for a missing key, an empty string and
            // anything that is not a string, none of which a spreadsheet would run.
            if (isset($cells[$cell_key][0]) && in_array($cells[$cell_key][0], self::FORMULA_PREFIXES)) {
                $cells[$cell_key] = "'" . $cells[$cell_key];
            }
        }

        $result = fputcsv(
            $handle,
            $cells,
            self::CSV_SEPARATOR,
            self::CSV_ENCLOSURE,
            self::CSV_ESCAPE
        );

        return $result;
    }

    /**
     * A row with the UTF-8 byte order mark taken off the front of its first cell, for a
     * header row: the mark a CSV made for Excel starts with is not part of the first column's
     * name.
     * @param array $row
     * @return array
     */
    public function removeBom($row)
    {
        $cells = $row;
        $first_key = array_key_first($cells);

        // An empty row has no first cell.
        if (is_null($first_key)) {
            return $cells;
        }

        $first_cell = $cells[$first_key];
        $bom_size = strlen(self::UTF8_BOM);

        if (is_string($first_cell) && strncmp($first_cell, self::UTF8_BOM, $bom_size) == 0) {
            $cells[$first_key] = substr($first_cell, $bom_size);
        }

        return $cells;
    }

    /**
     * Read the next row that holds data from a CSV handle, with the lib's separators.
     * A blank line holds none, so it is skipped.
     * @param resource $handle File handle from fopen
     * @param int $length Maximum line length (0 = unlimited)
     * @return array|false|null Row data; false at the end of the file and on a read error
     *                          (feof() tells the two apart); null for an invalid handle on
     *                          PHP 7.4.
     */
    public function getRow($handle, $length = 0)
    {
        // fgetcsv() returns a blank line as [ null ]. isset() is false only for that, for
        // false and for null, so a row that holds data leaves on the first, cheapest check.
        do {
            $row = fgetcsv(
                $handle,
                $length,
                self::CSV_SEPARATOR,
                self::CSV_ENCLOSURE,
                self::CSV_ESCAPE
            );
        } while (!isset($row[0]) && is_array($row));

        return $row;
    }

    /**
     * Read a whole CSV into assoc rows keyed by its header row (the inverse of
     * write()). Accepts a file OR an already-open readable stream (e.g.
     * php://memory): a file is read row by row under a shared lock and closed, so
     * memory holds the rows and never a second copy of the file; a borrowed
     * resource is read as-is and left open for the caller.
     *
     * Answers a Dj_App_Result with the rows in ->records: [] for a file that holds no
     * more than its header, and [] on any failure, so a short read is never taken for
     * a whole file. A failure's code names the step, `app.core.lib.csv.read.*`:
     * not_found, open_failed, lock_failed, read_failed (the read stopped before the
     * end of the file).
     * @param string|resource $file CSV file, or an open readable stream
     * @return Dj_App_Result
     */
    public function read($file)
    {
        $res_obj = new Dj_App_Result();
        $res_obj->records = [];

        $rows = [];
        $headers = [];
        $fp = null;
        $is_locked = false;

        // A borrowed stream (php://memory, say) is the caller's: read as-is and left open.
        // Only a file this call opens is unlocked and closed below.
        $is_own_handle = !is_resource($file);

        try {
            if ($is_own_handle) {
                if (!is_file($file)) {
                    throw new Dj_App_Exception('File not found', [ 'code' => 'app.core.lib.csv.read.not_found', 'file' => $file, ]);
                }

                // Binary mode: no platform line-ending translation, which fgetcsv relies on.
                $fp = fopen($file, 'rb');

                if (empty($fp)) {
                    throw new Dj_App_Exception('Failed to open file', [ 'code' => 'app.core.lib.csv.read.open_failed', 'file' => $file, ]);
                }

                // The shared lock waits out a write() holding LOCK_EX, so a file being
                // appended to is never read half written.
                $is_locked = flock($fp, LOCK_SH);

                if (empty($is_locked)) {
                    throw new Dj_App_Exception('Failed to lock file', [ 'code' => 'app.core.lib.csv.read.lock_failed', 'file' => $file, ]);
                }
            } else {
                $fp = $file;
            }

            while (!feof($fp)) {
                $row = $this->getRow($fp);

                if ($row === false || $row === null) {
                    break;
                }

                $row = Dj_App_String_Util::trim($row);

                // first row is the header → use its values as the keys, then skip it
                if (empty($headers)) {
                    $headers = $this->removeBom($row);
                    continue;
                }

                $assoc_row = [];

                foreach ($headers as $idx => $header) {
                    $assoc_row[$header] = isset($row[$idx]) ? $row[$idx] : '';
                }

                $rows[] = $assoc_row;
            }

            // getRow() answers false at the end of the file and on a read error alike; one
            // feof() after the last row tells them apart.
            $is_at_end = feof($fp);

            if (empty($is_at_end)) {
                $rows_read = count($rows);

                throw new Dj_App_Exception('Failed to read file', [ 'code' => 'app.core.lib.csv.read.read_failed', 'rows_read' => $rows_read, ]);
            }

            $res_obj->records = $rows;
            $res_obj->status(true);
        } catch (Exception $e) {
            $res_obj->populate($e);
        } finally {
            // The one cleanup for every way out of the try: the lock this call took is
            // released and the file it opened is closed; a borrowed stream stays open.
            // Neither result is branched on: the outcome is already in the Result, so a
            // failed unlock or close changes nothing this call returns.
            if ($is_locked) {
                flock($fp, LOCK_UN);
            }

            if ($is_own_handle && !empty($fp)) {
                fclose($fp);
            }
        }

        return $res_obj;
    }

    /**
     * Append associative rows to a CSV. By default the DATA carries the schema — each
     * row is an assoc array and its KEYS are the header — so callers needn't pass
     * column names. Every row is aligned to the resolved header (a value is taken per
     * column; a header the row lacks is written empty; a row key not in the header is
     * dropped), so any key order / missing keys still line up.
     *
     * Header source, in order:
     *   1. $extra_opts['columns'] if given — used as-is. The caller owns the schema;
     *      on an APPEND these MUST match the existing file's header, or the appended
     *      rows misalign.
     *   2. else an EXISTING file → its own on-disk header (read once, so appended
     *      rows line up).
     *   3. else a fresh file with rows → the FIRST record's keys.
     *   (A fresh file with no rows and no columns writes nothing.)
     *
     * $extra_opts (named keys, never positional):
     *   - 'append'  => 1|0    1 (default) appends; 0 overwrites the file from scratch.
     *   - 'columns' => array  explicit header (overrides the data); also lets an
     *                         empty result still write a header-only CSV.
     *   - 'formula_safe_keys' => array  the columns whose cells putRow() escapes as text.
     *   - 'bom'     => 1|0    1 starts a file this call begins with UTF8_BOM, so Excel reads
     *                         it as UTF-8; an append to a file that has rows adds none.
     *
     * An existing file's header is read without a leading UTF8_BOM, so appended rows line
     * up under its real first column. Locked LOCK_EX for the whole write.
     *
     * A failure's code names the step that refused, `app.core.lib.csv.write.*`:
     * nothing_to_write, mkdir_failed, open_failed, lock_failed, no_columns, bom_failed,
     * header_failed, row_failed, close_failed.
     *
     * @param string $csv_file Absolute CSV file location
     * @param array $rows Array of associative rows; their keys become the header when no 'columns'
     * @param array $extra_opts ['append' => 1|0, 'columns' => array, 'formula_safe_keys' => array, 'bom' => 1|0]
     * @return Dj_App_Result
     */
    public function write($csv_file, $rows, $extra_opts = [])
    {
        $res_obj = new Dj_App_Result();

        $columns = empty($extra_opts['columns']) ? [] : $extra_opts['columns'];
        $append = !isset($extra_opts['append']) || !empty($extra_opts['append']);
        $formula_safe_keys = empty($extra_opts['formula_safe_keys']) ? [] : $extra_opts['formula_safe_keys'];
        $is_bom_wanted = !empty($extra_opts['bom']);

        // no rows to take a header from AND no empty-rows fallback columns → nothing to write
        if (empty($rows) && empty($columns)) {
            $res_obj->msg = 'Nothing to write';
            $res_obj->code('app.core.lib.csv.write.nothing_to_write');

            return $res_obj;
        }

        $dir = dirname($csv_file);
        $fp = null;

        try {
            $mk_res_obj = Dj_App_File_Util::mkdir($dir);

            if ($mk_res_obj->isError()) {
                throw new Dj_App_Exception('Failed to create directory', [ 'code' => 'app.core.lib.csv.write.mkdir_failed', 'dir' => $dir, ]);
            }

            // The header read + append must happen under ONE lock — an atomic
            // copy-then-rename write would drop rows from overlapping writers, so
            // this keeps its own locked handle.
            // 'a+b' append (read + append): seek-to-0 reads the existing header while
            // every write still lands at EOF. 'w+b' truncates first for an explicit
            // overwrite.
            $mode = $append ? 'a+b' : 'w+b';
            $fp = fopen($csv_file, $mode);

            if (empty($fp)) {
                throw new Dj_App_Exception('Failed to open file', [ 'code' => 'app.core.lib.csv.write.open_failed', 'file' => $csv_file, ]);
            }

            $lock_res = flock($fp, LOCK_EX);

            if (empty($lock_res)) {
                throw new Dj_App_Exception('Failed to lock file', [ 'code' => 'app.core.lib.csv.write.lock_failed', 'file' => $csv_file, ]);
            }

            $file_stats = fstat($fp);
            $file_size = empty($file_stats['size']) ? 0 : (int) $file_stats['size'];

            // An explicit 'columns' is used as-is; otherwise derive the header — an
            // existing file from its own on-disk header (so appended rows align to
            // it), a fresh file from the first record's keys (the assoc data IS the
            // schema).
            if (empty($columns)) {
                if (!empty($file_size)) {
                    fseek($fp, 0);
                    $header_row = $this->getRow($fp);

                    if (!empty($header_row)) {
                        $header_row = $this->removeBom($header_row);
                        $columns = Dj_App_String_Util::trim($header_row);
                    }
                } elseif (!empty($rows)) {
                    $first_row = reset($rows);
                    $columns = array_keys($first_row);
                }

                // No header to take the columns from (an existing file whose header cannot be
                // read, or a first row with no keys): every row would land under no column,
                // so the write is refused before anything is written.
                if (empty($columns)) {
                    throw new Dj_App_Exception('No columns to write the rows under', [ 'code' => 'app.core.lib.csv.write.no_columns', 'file' => $csv_file, ]);
                }
            }

            if (empty($file_size)) {
                if ($is_bom_wanted) {
                    $bom_size = strlen(self::UTF8_BOM);
                    $bom_written = fwrite($fp, self::UTF8_BOM);

                    if ($bom_written != $bom_size) {
                        throw new Dj_App_Exception('Failed to write the byte order mark', [ 'code' => 'app.core.lib.csv.write.bom_failed', 'file' => $csv_file, ]);
                    }
                }

                $put_res = $this->putRow($fp, $columns);

                if (empty($put_res)) {
                    throw new Dj_App_Exception('Failed to write CSV header', [ 'code' => 'app.core.lib.csv.write.header_failed', 'file' => $csv_file, ]);
                }
            }

            // Each row goes out as a list in column order, so the columns to escape are named
            // by their positions; a header with a repeated name keeps every column that way.
            $formula_safe_columns = array_intersect($columns, $formula_safe_keys);
            $formula_safe_positions = array_keys($formula_safe_columns);
            $row_opts = [ 'formula_safe_keys' => $formula_safe_positions, ];

            foreach ($rows as $row) {
                $values = [];

                foreach ($columns as $col) {
                    $val = array_key_exists($col, $row) ? $row[$col] : '';
                    $val = is_null($val) ? '' : $val;
                    $values[] = $val;
                }

                $put_res = $this->putRow($fp, $values, $row_opts);

                if (empty($put_res)) {
                    throw new Dj_App_Exception('Failed to write CSV row', [ 'code' => 'app.core.lib.csv.write.row_failed', 'file' => $csv_file, ]);
                }
            }

            $res_obj->status(true);
        } catch (Exception $e) {
            $res_obj->populate($e);
        } finally {
            if (!empty($fp)) {
                // Closing drops the lock too, so the unlock's result needs no branch.
                flock($fp, LOCK_UN);
                $is_closed = fclose($fp);

                // A failed close can leave the last rows unflushed, so a write that had
                // succeeded is reported as failed.
                if (empty($is_closed) && $res_obj->isSuccess()) {
                    $res_obj->status(false);
                    $res_obj->msg = 'Failed to close file';
                    $res_obj->code('app.core.lib.csv.write.close_failed');
                }
            }
        }

        return $res_obj;
    }
}
