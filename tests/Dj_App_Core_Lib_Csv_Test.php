<?php
/**
 * Unit tests for Dj_App_Core_Lib_Csv. The framework's test runner loads the core and
 * this lib, so nothing is loaded here.
 */

use PHPUnit\Framework\TestCase;

class Dj_App_Core_Lib_Csv_Test extends TestCase
{
    private $test_dir;

    protected function setUp(): void
    {
        $this->test_dir = sys_get_temp_dir() . '/djebel_csv_lib_test_' . uniqid();
        $is_dir_made = mkdir($this->test_dir, 0755, true);

        $this->assertTrue($is_dir_made, 'Failed to make the test dir');
    }

    protected function tearDown(): void
    {
        $is_removed = $this->removeDir($this->test_dir);

        $this->assertTrue($is_removed, 'Failed to remove the test dir');
    }

    /**
     * Removes a test dir and everything in it, stopping at the first entry that
     * cannot be removed.
     * @param string $dir
     * @return bool
     */
    private function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return false;
        }

        $scan_result = scandir($dir);
        $exclude_items = [ '.', '..', ];
        $entries = array_diff($scan_result, $exclude_items);

        foreach ($entries as $entry) {
            $entry_loc = $dir . '/' . $entry;

            if (is_dir($entry_loc)) {
                $is_removed = $this->removeDir($entry_loc);
            } else {
                $is_removed = unlink($entry_loc);
            }

            if (empty($is_removed)) {
                return false;
            }
        }

        $rmdir_res = rmdir($dir);

        return $rmdir_res;
    }

    /**
     * Writes each list of cells as one row to an open handle and answers how many rows
     * landed, stopping at the first that does not.
     * @param resource $fp
     * @param array $cell_rows
     * @return int
     */
    private function putRows($fp, $cell_rows)
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $rows_put = 0;

        foreach ($cell_rows as $cells) {
            $row_size = $csv_obj->putRow($fp, $cells);

            if (empty($row_size)) {
                break;
            }

            $rows_put++;
        }

        return $rows_put;
    }

    /**
     * The file's lines without their line endings, failing the test when it cannot be
     * read.
     * @param string $csv_file
     * @return array
     */
    private function readLines($csv_file)
    {
        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertIsArray($lines, 'Failed to read the written file');

        return $lines;
    }

    public function testWriteCreatesFileWithHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/downloads.csv';

        $rows = [
            [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(2, $lines);
        $this->assertSame('date,channel,os', $lines[0]);
        $this->assertSame('2026-07-22,stable,windows', $lines[1]);
    }

    public function testWriteHonorsExplicitColumns()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/cols.csv';

        $rows = [
            [ 'b' => 2, 'a' => 1, 'dropped' => 9, ],
        ];

        $write_opts = [
            'columns' => [ 'a', 'b', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows, $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertSame('a,b', $lines[0]);
        $this->assertSame('1,2', $lines[1]);
    }

    public function testWritePreservesZeroValues()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/zero.csv';

        $rows = [
            [ 'count' => 0, 'label' => '0', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertSame('0,0', $lines[1]);
    }

    public function testWriteAppendAlignsRowToExistingHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/align.csv';

        $first_rows = [
            [ 'a' => 1, 'b' => 2, ],
        ];

        $fixture_res_obj = $csv_obj->write($csv_file, $first_rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the first rows');

        // Different key ORDER, a missing header key, and an extra one — the row must
        // still line up under the on-disk header.
        $second_rows = [
            [ 'extra' => 'x', 'b' => 22, ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $second_rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(3, $lines);
        $this->assertSame('a,b', $lines[0]);
        $this->assertSame(',22', $lines[2]);
    }

    public function testWriteOverwriteReplacesFile()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/overwrite.csv';

        $first_rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
        ];

        $fixture_res_obj = $csv_obj->write($csv_file, $first_rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the first rows');

        $second_rows = [
            [ 'fresh' => 'yes', ],
        ];

        $write_opts = [
            'append' => 0,
        ];

        $write_res_obj = $csv_obj->write($csv_file, $second_rows, $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(2, $lines);
        $this->assertSame('fresh', $lines[0]);
        $this->assertSame('yes', $lines[1]);
    }

    public function testWriteAppendsWithoutDuplicateHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/append.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        $first_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($first_res_obj->isSuccess(), 'Failed to write the first rows');

        $second_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($second_res_obj->isSuccess(), 'Failed to append the second rows');

        $lines = $this->readLines($csv_file);

        $this->assertCount(3, $lines);
        $this->assertSame('a', $lines[0]);
        $this->assertNotSame('a', $lines[1]);
    }

    public function testWriteWithEmptyRowsAnswersError()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/empty.csv';

        $write_res_obj = $csv_obj->write($csv_file, []);

        $this->assertTrue($write_res_obj->isError());
        $this->assertSame('app.core.lib.csv.write.nothing_to_write', $write_res_obj->code());
        $this->assertFileDoesNotExist($csv_file);
    }

    /**
     * Pins that a refused write names its step in the code, so a caller branches on
     * the code instead of reading the message: a directory that cannot be made,
     * because a file already holds its name, answers mkdir_failed.
     */
    public function testWriteUnmakeableDirAnswersMkdirCode()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $blocking_file = $this->test_dir . '/taken';

        $rows = [
            [ 'a' => 1, ],
        ];

        $fixture_res_obj = $csv_obj->write($blocking_file, $rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the blocking file');

        $csv_file = $blocking_file . '/sub/rows.csv';
        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isError());
        $this->assertSame('app.core.lib.csv.write.mkdir_failed', $write_res_obj->code());
    }

    public function testWriteEmptyRowsWithColumnsWritesHeaderOnly()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/header_only.csv';

        $write_opts = [
            'columns' => [ 'date', 'channel', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, [], $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(1, $lines);
        $this->assertSame('date,channel', $lines[0]);
    }

    public function testWriteCreatesDirectory()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/2026/07/22.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());
        $this->assertFileExists($csv_file);
    }

    public function testWriteMultipleRows()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/multi.csv';

        $rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
            [ 'a' => 3, ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(4, $lines);
    }

    public function testPutAndGetRow()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fp = fopen('php://memory', 'w+b');

        $this->assertIsResource($fp, 'Failed to open the memory stream');

        // Commas and quotes must survive the quoting roundtrip.
        $row = [ 'plain', 'with, comma', 'with "quotes"', ];

        $put_size = $csv_obj->putRow($fp, $row);

        $this->assertNotEmpty($put_size);

        $is_rewound = rewind($fp);

        $this->assertTrue($is_rewound, 'Failed to rewind the memory stream');

        $read_row = $csv_obj->getRow($fp);

        $this->assertSame($row, $read_row);

        $is_closed = fclose($fp);

        $this->assertTrue($is_closed, 'Failed to close the memory stream');
    }

    public function testReadRoundTrip()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/roundtrip.csv';

        $rows = [
            [ 'file' => 'oterm-1.2.0.zip', 'user_agent' => 'oterm-updater/1.1 (a, "b")', ],
            [ 'file' => 'oterm-1.1.0.zip', 'user_agent' => 'curl/8.7.1', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());
        $this->assertSame($rows, $read_res_obj->records);
    }

    public function testReadBorrowedStreamStaysOpen()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fp = fopen('php://memory', 'w+b');

        $this->assertIsResource($fp, 'Failed to open the memory stream');

        $cell_rows = [
            [ 'a', 'b', ],
            [ '1', '2', ],
        ];

        $rows_put = $this->putRows($fp, $cell_rows);

        $this->assertSame(2, $rows_put, 'Failed to write the stream rows');

        $is_rewound = rewind($fp);

        $this->assertTrue($is_rewound, 'Failed to rewind the memory stream');

        $read_res_obj = $csv_obj->read($fp);

        $this->assertTrue($read_res_obj->isSuccess());

        $expected_rows = [
            [ 'a' => '1', 'b' => '2', ],
        ];

        $this->assertSame($expected_rows, $read_res_obj->records);

        // Borrowed resource must be left open for the caller.
        $this->assertIsResource($fp);

        $is_closed = fclose($fp);

        $this->assertTrue($is_closed, 'Failed to close the memory stream');
    }

    /**
     * Pins that a missing file is reported as not_found, never as an empty file.
     */
    public function testReadMissingFileAnswersNotFound()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $missing_file = $this->test_dir . '/nope.csv';

        $read_res_obj = $csv_obj->read($missing_file);

        $this->assertTrue($read_res_obj->isError());
        $this->assertSame('app.core.lib.csv.read.not_found', $read_res_obj->code());
        $this->assertEmpty($read_res_obj->records);
    }

    /**
     * Pins that a file holding only its header reads as no rows, not as a row made
     * of the header's own names.
     */
    public function testReadHeaderOnlyFileReturnsEmpty()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/header_only_read.csv';

        $write_opts = [
            'columns' => [ 'date', 'channel', ],
        ];

        $fixture_res_obj = $csv_obj->write($csv_file, [], $write_opts);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the header-only fixture');

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());
        $this->assertIsArray($read_res_obj->records);
        $this->assertEmpty($read_res_obj->records);
    }

    /**
     * Pins that a blank line between rows is skipped, not read as a row of empty values.
     */
    public function testReadSkipsBlankLineBetweenRows()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = __DIR__ . '/data/blank_line_middle.csv';

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());

        $expected_rows = [
            [ 'date' => '2026-12-01', 'os' => 'macos', ],
            [ 'date' => '2026-12-02', 'os' => 'linux', ],
        ];

        $this->assertSame($expected_rows, $read_res_obj->records);
    }

    /**
     * Pins that a blank first line is skipped, so the header is the first line that holds
     * data and no column is lost.
     */
    public function testReadSkipsBlankFirstLine()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = __DIR__ . '/data/blank_line_first.csv';

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());

        $expected_rows = [
            [ 'date' => '2026-12-01', 'os' => 'macos', ],
        ];

        $this->assertSame($expected_rows, $read_res_obj->records);
    }

    /**
     * Pins that an append to a file opening with a blank line aligns to the real header
     * on the next line. The fixture is copied first, since the append is what is tested.
     */
    public function testWriteAppendAfterBlankFirstLineAlignsToHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fixture_file = __DIR__ . '/data/blank_line_first.csv';
        $csv_file = $this->test_dir . '/blank_first_append.csv';

        $is_copied = copy($fixture_file, $csv_file);

        $this->assertTrue($is_copied, 'Failed to copy the blank-first-line fixture');

        $rows = [
            [ 'os' => 'linux', 'date' => '2026-12-02', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(4, $lines);
        $this->assertSame('2026-12-02,linux', $lines[3]);
    }

    /**
     * Pins that an append to a file whose header cannot be read is refused with a code and
     * leaves the file as it was, instead of writing every row under no column and
     * answering success.
     */
    public function testWriteAppendWithoutReadableHeaderAnswersNoColumns()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fixture_file = __DIR__ . '/data/blank_only.csv';
        $csv_file = $this->test_dir . '/blank_only_append.csv';

        $is_copied = copy($fixture_file, $csv_file);

        $this->assertTrue($is_copied, 'Failed to copy the blank-only fixture');

        $rows = [
            [ 'date' => '2026-12-02', 'os' => 'linux', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isError());
        $this->assertSame('app.core.lib.csv.write.no_columns', $write_res_obj->code());

        $lines = $this->readLines($csv_file);

        $this->assertCount(1, $lines, 'The refused append must leave the file as it was');
    }

    /**
     * Pins that a row shorter than the header reads with '' under the columns it
     * lacks, and that padded cells come back trimmed, so every row carries every key.
     */
    public function testReadShortRowFillsMissingColumns()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/short_row.csv';
        $fp = fopen($csv_file, 'wb');

        $this->assertIsResource($fp, 'Failed to open the short-row fixture');

        $cell_rows = [
            [ 'a', 'b', 'c', ],
            [ ' 1 ', '2', ],
        ];

        $rows_put = $this->putRows($fp, $cell_rows);

        $this->assertSame(2, $rows_put, 'Failed to write the fixture rows');

        $is_closed = fclose($fp);

        $this->assertTrue($is_closed, 'Failed to close the short-row fixture');

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());

        $expected_rows = [
            [ 'a' => '1', 'b' => '2', 'c' => '', ],
        ];

        $this->assertSame($expected_rows, $read_res_obj->records);
    }

    /**
     * Pins that Cyrillic and emoji cells survive the write and the trimmed read as
     * valid UTF-8, since the read trims every cell.
     */
    public function testReadMultibyteRoundTrip()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/multibyte.csv';

        $rows = [
            [ 'vendor' => 'Бензиностанция „Изток“', 'note' => 'зареждане ⛽', ],
        ];

        $write_res_obj = $csv_obj->write($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($read_res_obj->isSuccess());

        $read_rows = $read_res_obj->records;

        $this->assertSame($rows, $read_rows);

        $read_vendor = $read_rows[0]['vendor'];
        $is_valid_utf8 = mb_check_encoding($read_vendor, 'UTF-8');

        $this->assertTrue($is_valid_utf8);
    }

    /**
     * Pins that a read that stops before the end of the file is reported as read_failed with
     * no rows, so the rows read until then are never taken for the whole file.
     */
    public function testReadFailingStreamAnswersReadFailed()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $is_registered = stream_wrapper_register('djcsvfail', 'Dj_App_Core_Lib_Csv_Test_Failing_Stream');

        $this->assertTrue($is_registered, 'Failed to register the failing stream');

        try {
            $fp = fopen('djcsvfail://rows', 'rb');

            $this->assertIsResource($fp, 'Failed to open the failing stream');

            $read_res_obj = $csv_obj->read($fp);

            $this->assertTrue($read_res_obj->isError());
            $this->assertSame('app.core.lib.csv.read.read_failed', $read_res_obj->code());
            $this->assertEmpty($read_res_obj->records);

            $is_closed = fclose($fp);

            $this->assertTrue($is_closed, 'Failed to close the failing stream');
        } finally {
            $is_unregistered = stream_wrapper_unregister('djcsvfail');

            $this->assertTrue($is_unregistered, 'Failed to unregister the failing stream');
        }
    }

    /**
     * Pins that every caller shares one lib instance, so a site never builds its own.
     */
    public function testGetInstanceReturnsTheSameObject()
    {
        $first_obj = Dj_App_Core_Lib_Csv::getInstance();
        $second_obj = Dj_App_Core_Lib_Csv::getInstance();

        $this->assertInstanceOf(Dj_App_Core_Lib_Csv::class, $first_obj);
        $this->assertSame($first_obj, $second_obj);
    }

    /**
     * Pins that a cell named in formula_safe_keys and starting with a character a spreadsheet
     * runs as a formula is written with a leading apostrophe, and that every other cell, a
     * number such as -12.50 in an unnamed column included, is written as given.
     */
    public function testPutRowEscapesOnlyTheFormulaSafeKeys()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fp = fopen('php://memory', 'w+b');

        $this->assertIsResource($fp, 'Failed to open a memory stream');

        $cells = [
            'title' => '=1+2',
            'notes' => '@SUM(A1)',
            'vendor' => 'Shell',
            'amount' => '-12.50',
            'code' => '=FIXED',
        ];

        $put_opts = [ 'formula_safe_keys' => [ 'title', 'notes', 'vendor', ], ];
        $row_size = $csv_obj->putRow($fp, $cells, $put_opts);

        $this->assertNotEmpty($row_size, 'the row is written');

        $is_rewound = rewind($fp);
        $written_row = $csv_obj->getRow($fp);
        $is_closed = fclose($fp);

        $this->assertTrue($is_rewound && $is_closed, 'the memory stream is rewound and closed');
        $this->assertSame([ "'=1+2", "'@SUM(A1)", 'Shell', '-12.50', '=FIXED', ], $written_row, 'only the named text cells get the apostrophe');
    }

    /**
     * Pins write() passing formula_safe_keys on to each row, and its bom option putting the
     * UTF-8 byte order mark ahead of the header of a fresh file, so Excel reads it as UTF-8.
     */
    public function testWriteEscapesFormulaSafeKeysAndStartsWithTheBom()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/export.csv';

        $rows = [
            [ 'date' => '2026-03-02', 'title' => '+cmd', 'amount' => '-5', ],
        ];

        $write_opts = [ 'formula_safe_keys' => [ 'title', ], 'bom' => 1, ];
        $write_res_obj = $csv_obj->write($csv_file, $rows, $write_opts);

        $this->assertTrue($write_res_obj->isSuccess(), 'the file is written');

        $lines = $this->readLines($csv_file);

        $this->assertSame(Dj_App_Core_Lib_Csv::UTF8_BOM . 'date,title,amount', $lines[0], 'the header follows the byte order mark');
        $this->assertSame("2026-03-02,'+cmd,-5", $lines[1], 'the named cell is escaped and the number is not');
    }

    /**
     * Pins that a file starting with the UTF-8 byte order mark reads back with its real first
     * column name, and that a write appending to it lines up under that header: the mark is
     * not part of the name, and a CSV made for Excel carries it.
     */
    public function testReadAndAppendIgnoreALeadingBom()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/with_bom.csv';
        $csv_body = Dj_App_Core_Lib_Csv::UTF8_BOM . "date,amount\n2026-01-01,10\n";
        $write_res_obj = Dj_App_File_Util::write($csv_file, $csv_body);

        $this->assertTrue($write_res_obj->isSuccess(), 'the fixture file is written');

        $append_rows = [
            [ 'amount' => '20', 'date' => '2026-01-02', ],
        ];

        $append_res_obj = $csv_obj->write($csv_file, $append_rows);
        $read_res_obj = $csv_obj->read($csv_file);

        $this->assertTrue($append_res_obj->isSuccess(), 'the row is appended');
        $this->assertTrue($read_res_obj->isSuccess(), 'the file reads back');

        $expected_rows = [
            [ 'date' => '2026-01-01', 'amount' => '10', ],
            [ 'date' => '2026-01-02', 'amount' => '20', ],
        ];

        $this->assertSame($expected_rows, $read_res_obj->records, 'the first column is date, and the appended row lines up under it');
    }
}

/**
 * A read-only stream that serves a header and two rows, then fails the next read while not
 * at its end: the case a short read must not pass for a whole file. The method names are
 * the ones PHP's stream wrapper protocol calls.
 */
class Dj_App_Core_Lib_Csv_Test_Failing_Stream
{
    public $context;
    private $reads = 0;

    public function stream_open($file, $mode, $options, $opened_file)
    {
        return true;
    }

    public function stream_read($count)
    {
        $this->reads++;

        if ($this->reads == 1) {
            return "date,os\n2026-12-01,macos\n2026-12-02,linux\n";
        }

        return false;
    }

    public function stream_eof()
    {
        return false;
    }

    public function stream_stat()
    {
        return [];
    }
}
