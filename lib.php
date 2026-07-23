<?php
/*
lib_id: djebel-core-lib-csv
lib_name: Djebel Core CSV
version: 1.0.0
description: Assoc-row CSV reading and writing — row KEYS carry the schema, appended rows align to the on-disk header, and every write holds LOCK_EX.
min_php_ver: 7.4
*/

// Not a plugin — it registers no hooks. Depends on Dj_App_File_Util, Dj_App_String_Util,
// Dj_App_Result and Dj_App_Exception, so its unit tests load those files plus this one —
// no web request and no bootstrap needed.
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

    /**
     * Write a row to a CSV handle with the lib's separators.
     * @param resource $handle File handle from fopen
     * @param array $row
     * @return int|false Bytes written, false on failure.
     */
    public static function putCsvRow($handle, $row)
    {
        $result = fputcsv(
            $handle,
            $row,
            self::CSV_SEPARATOR,
            self::CSV_ENCLOSURE,
            self::CSV_ESCAPE
        );

        return $result;
    }

    /**
     * Read a row from a CSV handle with the lib's separators.
     * @param resource $handle File handle from fopen
     * @param int $length Maximum line length (0 = unlimited)
     * @return array|false|null Row data, false on error, null on EOF.
     */
    public static function getCsvRow($handle, $length = 0)
    {
        $row = fgetcsv(
            $handle,
            $length,
            self::CSV_SEPARATOR,
            self::CSV_ENCLOSURE,
            self::CSV_ESCAPE
        );

        return $row;
    }

    /**
     * Read a whole CSV into assoc rows keyed by its header row (the inverse of
     * writeCsv). Accepts a file OR an already-open readable stream (e.g.
     * php://memory): a file is pulled through the framework's flock'd reader; a
     * borrowed resource is read as-is and left open for the caller. Returns []
     * when the file is missing or has no header row.
     * @param string|resource $file CSV file, or an open readable stream
     * @return array Array of assoc rows
     */
    public static function readCsv($file)
    {
        // default: we don't own the handle (a borrowed stream like php://memory is
        // the caller's — used as-is, left open). Flipped true only when WE open the
        // memory stream below.
        $own_fp = false;

        if (is_resource($file)) {
            $fp = $file;
        } else {
            // djebel's flock'd reader pulls the bytes; a memory stream then feeds
            // the same row parser the borrowed-stream case uses.
            $read_res = Dj_App_File_Util::read($file);

            if ($read_res->isError() || empty($read_res->output)) {
                return [];
            }

            $fp = fopen('php://memory', 'w+b');

            if (empty($fp)) {
                return [];
            }

            fwrite($fp, $read_res->output);
            rewind($fp);
            $own_fp = true;
        }

        $rows = [];
        $headers = [];

        try {
            while (!feof($fp)) {
                $row = Dj_App_Core_Lib_Csv::getCsvRow($fp);

                if ($row === false || $row === null) {
                    break;
                }

                $row = Dj_App_String_Util::trim($row);

                // first row is the header → use its values as the keys, then skip it
                if (empty($headers)) {
                    $headers = $row;
                    continue;
                }

                $assoc_row = [];

                foreach ($headers as $idx => $header) {
                    $assoc_row[$header] = isset($row[$idx]) ? $row[$idx] : '';
                }

                $rows[] = $assoc_row;
            }
        } finally {
            // close only what WE opened (the memory stream — file locking already
            // happened inside the reader); a borrowed resource stays open
            if ($own_fp && !empty($fp)) {
                fclose($fp);
            }
        }

        return $rows;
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
     *
     * Locked LOCK_EX for the whole write.
     *
     * @param string $csv_file Absolute CSV file location
     * @param array $rows Array of associative rows; their keys become the header when no 'columns'
     * @param array $extra_opts ['append' => 1|0, 'columns' => array]
     * @return Dj_App_Result
     */
    public static function writeCsv($csv_file, $rows, $extra_opts = [])
    {
        $res_obj = new Dj_App_Result();

        $columns = empty($extra_opts['columns']) ? [] : $extra_opts['columns'];
        $append = !isset($extra_opts['append']) || !empty($extra_opts['append']);

        // no rows to take a header from AND no empty-rows fallback columns → nothing to write
        if (empty($rows) && empty($columns)) {
            $res_obj->msg = 'Nothing to write';

            return $res_obj;
        }

        $dir = dirname($csv_file);
        $fp = null;

        try {
            $mk_res = Dj_App_File_Util::mkdir($dir);

            if ($mk_res->isError()) {
                throw new Dj_App_Exception('Failed to create directory', [ 'dir' => $dir, ]);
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
                throw new Dj_App_Exception('Failed to open file', [ 'file' => $csv_file, ]);
            }

            $lock_res = flock($fp, LOCK_EX);

            if (empty($lock_res)) {
                throw new Dj_App_Exception('Failed to lock file', [ 'file' => $csv_file, ]);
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
                    $header_row = Dj_App_Core_Lib_Csv::getCsvRow($fp);

                    if (!empty($header_row)) {
                        $columns = Dj_App_String_Util::trim($header_row);
                    }
                } elseif (!empty($rows)) {
                    $first_row = reset($rows);
                    $columns = array_keys($first_row);
                }
            }

            if (empty($file_size)) {
                $put_res = Dj_App_Core_Lib_Csv::putCsvRow($fp, $columns);

                if (empty($put_res)) {
                    throw new Dj_App_Exception('Failed to write CSV header', [ 'file' => $csv_file, ]);
                }
            }

            foreach ($rows as $row) {
                $values = [];

                foreach ($columns as $col) {
                    $val = array_key_exists($col, $row) ? $row[$col] : '';
                    $val = is_null($val) ? '' : $val;
                    $values[] = $val;
                }

                $put_res = Dj_App_Core_Lib_Csv::putCsvRow($fp, $values);

                if (empty($put_res)) {
                    throw new Dj_App_Exception('Failed to write CSV row', [ 'file' => $csv_file, ]);
                }
            }

            $res_obj->status(true);
        } catch (Exception $e) {
            $res_obj->msg = $e->getMessage();
        } finally {
            if (!empty($fp)) {
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }

        return $res_obj;
    }
}
