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
            $row_size = $csv_obj->putCsvRow($fp, $cells);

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

    public function testWriteCsvCreatesFileWithHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/downloads.csv';

        $rows = [
            [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(2, $lines);
        $this->assertSame('date,channel,os', $lines[0]);
        $this->assertSame('2026-07-22,stable,windows', $lines[1]);
    }

    public function testWriteCsvHonorsExplicitColumns()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/cols.csv';

        $rows = [
            [ 'b' => 2, 'a' => 1, 'dropped' => 9, ],
        ];

        $write_opts = [
            'columns' => [ 'a', 'b', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows, $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertSame('a,b', $lines[0]);
        $this->assertSame('1,2', $lines[1]);
    }

    public function testWriteCsvPreservesZeroValues()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/zero.csv';

        $rows = [
            [ 'count' => 0, 'label' => '0', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertSame('0,0', $lines[1]);
    }

    public function testWriteCsvAppendAlignsRowToExistingHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/align.csv';

        $first_rows = [
            [ 'a' => 1, 'b' => 2, ],
        ];

        $fixture_res_obj = $csv_obj->writeCsv($csv_file, $first_rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the first rows');

        // Different key ORDER, a missing header key, and an extra one — the row must
        // still line up under the on-disk header.
        $second_rows = [
            [ 'extra' => 'x', 'b' => 22, ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $second_rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(3, $lines);
        $this->assertSame('a,b', $lines[0]);
        $this->assertSame(',22', $lines[2]);
    }

    public function testWriteCsvOverwriteReplacesFile()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/overwrite.csv';

        $first_rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
        ];

        $fixture_res_obj = $csv_obj->writeCsv($csv_file, $first_rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the first rows');

        $second_rows = [
            [ 'fresh' => 'yes', ],
        ];

        $write_opts = [
            'append' => 0,
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $second_rows, $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(2, $lines);
        $this->assertSame('fresh', $lines[0]);
        $this->assertSame('yes', $lines[1]);
    }

    public function testWriteCsvAppendsWithoutDuplicateHeader()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/append.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        $first_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($first_res_obj->isSuccess(), 'Failed to write the first rows');

        $second_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($second_res_obj->isSuccess(), 'Failed to append the second rows');

        $lines = $this->readLines($csv_file);

        $this->assertCount(3, $lines);
        $this->assertSame('a', $lines[0]);
        $this->assertNotSame('a', $lines[1]);
    }

    public function testWriteCsvWithEmptyRowsAnswersError()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/empty.csv';

        $write_res_obj = $csv_obj->writeCsv($csv_file, []);

        $this->assertTrue($write_res_obj->isError());
        $this->assertSame('app.core.lib.csv.write_csv.nothing_to_write', $write_res_obj->code());
        $this->assertFileDoesNotExist($csv_file);
    }

    /**
     * Pins that a refused write names its step in the code, so a caller branches on
     * the code instead of reading the message: a directory that cannot be made,
     * because a file already holds its name, answers mkdir_failed.
     */
    public function testWriteCsvUnmakeableDirAnswersMkdirCode()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $blocking_file = $this->test_dir . '/taken';

        $rows = [
            [ 'a' => 1, ],
        ];

        $fixture_res_obj = $csv_obj->writeCsv($blocking_file, $rows);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the blocking file');

        $csv_file = $blocking_file . '/sub/rows.csv';
        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isError());
        $this->assertSame('app.core.lib.csv.write_csv.mkdir_failed', $write_res_obj->code());
    }

    public function testWriteCsvEmptyRowsWithColumnsWritesHeaderOnly()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/header_only.csv';

        $write_opts = [
            'columns' => [ 'date', 'channel', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, [], $write_opts);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(1, $lines);
        $this->assertSame('date,channel', $lines[0]);
    }

    public function testWriteCsvCreatesDirectory()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/2026/07/22.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());
        $this->assertFileExists($csv_file);
    }

    public function testWriteCsvMultipleRows()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/multi.csv';

        $rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
            [ 'a' => 3, ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $lines = $this->readLines($csv_file);

        $this->assertCount(4, $lines);
    }

    public function testPutAndGetCsvRow()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $fp = fopen('php://memory', 'w+b');

        $this->assertIsResource($fp, 'Failed to open the memory stream');

        // Commas and quotes must survive the quoting roundtrip.
        $row = [ 'plain', 'with, comma', 'with "quotes"', ];

        $put_size = $csv_obj->putCsvRow($fp, $row);

        $this->assertNotEmpty($put_size);

        $is_rewound = rewind($fp);

        $this->assertTrue($is_rewound, 'Failed to rewind the memory stream');

        $read_row = $csv_obj->getCsvRow($fp);

        $this->assertSame($row, $read_row);

        $is_closed = fclose($fp);

        $this->assertTrue($is_closed, 'Failed to close the memory stream');
    }

    public function testReadCsvRoundTrip()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/roundtrip.csv';

        $rows = [
            [ 'file' => 'oterm-1.2.0.zip', 'user_agent' => 'oterm-updater/1.1 (a, "b")', ],
            [ 'file' => 'oterm-1.1.0.zip', 'user_agent' => 'curl/8.7.1', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $read_rows = $csv_obj->readCsv($csv_file);

        $this->assertSame($rows, $read_rows);
    }

    public function testReadCsvBorrowedStreamStaysOpen()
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

        $read_rows = $csv_obj->readCsv($fp);

        $expected_rows = [
            [ 'a' => '1', 'b' => '2', ],
        ];

        $this->assertSame($expected_rows, $read_rows);

        // Borrowed resource must be left open for the caller.
        $this->assertIsResource($fp);

        $is_closed = fclose($fp);

        $this->assertTrue($is_closed, 'Failed to close the memory stream');
    }

    public function testReadCsvMissingFileReturnsEmpty()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $missing_file = $this->test_dir . '/nope.csv';

        $read_rows = $csv_obj->readCsv($missing_file);

        $this->assertIsArray($read_rows);
        $this->assertEmpty($read_rows);
    }

    /**
     * Pins that a file holding only its header reads as no rows, not as a row made
     * of the header's own names.
     */
    public function testReadCsvHeaderOnlyFileReturnsEmpty()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/header_only_read.csv';

        $write_opts = [
            'columns' => [ 'date', 'channel', ],
        ];

        $fixture_res_obj = $csv_obj->writeCsv($csv_file, [], $write_opts);

        $this->assertTrue($fixture_res_obj->isSuccess(), 'Failed to write the header-only fixture');

        $read_rows = $csv_obj->readCsv($csv_file);

        $this->assertIsArray($read_rows);
        $this->assertEmpty($read_rows);
    }

    /**
     * Pins that a row shorter than the header reads with '' under the columns it
     * lacks, and that padded cells come back trimmed, so every row carries every key.
     */
    public function testReadCsvShortRowFillsMissingColumns()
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

        $read_rows = $csv_obj->readCsv($csv_file);

        $expected_rows = [
            [ 'a' => '1', 'b' => '2', 'c' => '', ],
        ];

        $this->assertSame($expected_rows, $read_rows);
    }

    /**
     * Pins that Cyrillic and emoji cells survive the write and the trimmed read as
     * valid UTF-8, since the read trims every cell.
     */
    public function testReadCsvMultibyteRoundTrip()
    {
        $csv_obj = Dj_App_Core_Lib_Csv::getInstance();
        $csv_file = $this->test_dir . '/multibyte.csv';

        $rows = [
            [ 'vendor' => 'Бензиностанция „Изток“', 'note' => 'зареждане ⛽', ],
        ];

        $write_res_obj = $csv_obj->writeCsv($csv_file, $rows);

        $this->assertTrue($write_res_obj->isSuccess());

        $read_rows = $csv_obj->readCsv($csv_file);

        $this->assertSame($rows, $read_rows);

        $read_vendor = $read_rows[0]['vendor'];
        $is_valid_utf8 = mb_check_encoding($read_vendor, 'UTF-8');

        $this->assertTrue($is_valid_utf8);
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
}
