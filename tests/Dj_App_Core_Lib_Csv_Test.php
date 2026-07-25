<?php
/**
 * Unit tests for Dj_App_Core_Lib_Csv. Run via the lib's test bootstrap (see the
 * readme) — the CORE loads every core lib itself; nothing is hand-listed here.
 */

use PHPUnit\Framework\TestCase;

class Dj_App_Core_Lib_Csv_Test extends TestCase
{
    private $test_dir;

    protected function setUp(): void
    {
        $this->test_dir = sys_get_temp_dir() . '/djebel_csv_lib_test_' . uniqid();
        mkdir($this->test_dir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->test_dir);
    }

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
                $this->removeDir($entry_loc);
            } else {
                unlink($entry_loc);
            }
        }

        $rmdir_res = rmdir($dir);

        return $rmdir_res;
    }

    public function testWriteCsvCreatesFileWithHeader()
    {
        $csv_file = $this->test_dir . '/downloads.csv';

        $rows = [
            [ 'date' => '2026-07-22', 'channel' => 'stable', 'os' => 'windows', ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $this->assertTrue($write_res->isSuccess());
        $this->assertFileExists($csv_file);

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(2, $lines);
        $this->assertSame('date,channel,os', $lines[0]);
        $this->assertSame('2026-07-22,stable,windows', $lines[1]);
    }

    public function testWriteCsvHonorsExplicitColumns()
    {
        $csv_file = $this->test_dir . '/cols.csv';

        $rows = [
            [ 'b' => 2, 'a' => 1, 'dropped' => 9, ],
        ];

        $write_opts = [
            'columns' => [ 'a', 'b', ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows, $write_opts);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertSame('a,b', $lines[0]);
        $this->assertSame('1,2', $lines[1]);
    }

    public function testWriteCsvPreservesZeroValues()
    {
        $csv_file = $this->test_dir . '/zero.csv';

        $rows = [
            [ 'count' => 0, 'label' => '0', ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertSame('0,0', $lines[1]);
    }

    public function testWriteCsvAppendAlignsRowToExistingHeader()
    {
        $csv_file = $this->test_dir . '/align.csv';

        $first_rows = [
            [ 'a' => 1, 'b' => 2, ],
        ];

        Dj_App_Core_Lib_Csv::writeCsv($csv_file, $first_rows);

        // Different key ORDER, a missing header key, and an extra one — the row must
        // still line up under the on-disk header.
        $second_rows = [
            [ 'extra' => 'x', 'b' => 22, ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $second_rows);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(3, $lines);
        $this->assertSame('a,b', $lines[0]);
        $this->assertSame(',22', $lines[2]);
    }

    public function testWriteCsvOverwriteReplacesFile()
    {
        $csv_file = $this->test_dir . '/overwrite.csv';

        $first_rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
        ];

        Dj_App_Core_Lib_Csv::writeCsv($csv_file, $first_rows);

        $second_rows = [
            [ 'fresh' => 'yes', ],
        ];

        $write_opts = [
            'append' => 0,
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $second_rows, $write_opts);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(2, $lines);
        $this->assertSame('fresh', $lines[0]);
        $this->assertSame('yes', $lines[1]);
    }

    public function testWriteCsvAppendsWithoutDuplicateHeader()
    {
        $csv_file = $this->test_dir . '/append.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);
        Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(3, $lines);
        $this->assertSame('a', $lines[0]);
        $this->assertNotSame('a', $lines[1]);
    }

    public function testWriteCsvWithEmptyRowsAnswersError()
    {
        $csv_file = $this->test_dir . '/empty.csv';

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, []);

        $this->assertTrue($write_res->isError());
        $this->assertFileDoesNotExist($csv_file);
    }

    public function testWriteCsvEmptyRowsWithColumnsWritesHeaderOnly()
    {
        $csv_file = $this->test_dir . '/header_only.csv';

        $write_opts = [
            'columns' => [ 'date', 'channel', ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, [], $write_opts);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(1, $lines);
        $this->assertSame('date,channel', $lines[0]);
    }

    public function testWriteCsvCreatesDirectory()
    {
        $csv_file = $this->test_dir . '/2026/07/22.csv';

        $rows = [
            [ 'a' => 1, ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $this->assertTrue($write_res->isSuccess());
        $this->assertFileExists($csv_file);
    }

    public function testWriteCsvMultipleRows()
    {
        $csv_file = $this->test_dir . '/multi.csv';

        $rows = [
            [ 'a' => 1, ],
            [ 'a' => 2, ],
            [ 'a' => 3, ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $this->assertTrue($write_res->isSuccess());

        $lines = file($csv_file, FILE_IGNORE_NEW_LINES);

        $this->assertCount(4, $lines);
    }

    public function testPutAndGetCsvRow()
    {
        $fp = fopen('php://memory', 'w+b');

        // Commas and quotes must survive the quoting roundtrip.
        $row = [ 'plain', 'with, comma', 'with "quotes"', ];

        $put_res = Dj_App_Core_Lib_Csv::putCsvRow($fp, $row);

        $this->assertNotEmpty($put_res);

        rewind($fp);
        $read_row = Dj_App_Core_Lib_Csv::getCsvRow($fp);

        $this->assertSame($row, $read_row);

        fclose($fp);
    }

    public function testReadCsvRoundTrip()
    {
        $csv_file = $this->test_dir . '/roundtrip.csv';

        $rows = [
            [ 'file' => 'oterm-1.2.0.zip', 'user_agent' => 'oterm-updater/1.1 (a, "b")', ],
            [ 'file' => 'oterm-1.1.0.zip', 'user_agent' => 'curl/8.7.1', ],
        ];

        $write_res = Dj_App_Core_Lib_Csv::writeCsv($csv_file, $rows);

        $this->assertTrue($write_res->isSuccess());

        $read_rows = Dj_App_Core_Lib_Csv::readCsv($csv_file);

        $this->assertSame($rows, $read_rows);
    }

    public function testReadCsvBorrowedStreamStaysOpen()
    {
        $fp = fopen('php://memory', 'w+b');

        Dj_App_Core_Lib_Csv::putCsvRow($fp, [ 'a', 'b', ]);
        Dj_App_Core_Lib_Csv::putCsvRow($fp, [ '1', '2', ]);
        rewind($fp);

        $read_rows = Dj_App_Core_Lib_Csv::readCsv($fp);

        $expected_rows = [
            [ 'a' => '1', 'b' => '2', ],
        ];

        $this->assertSame($expected_rows, $read_rows);

        // Borrowed resource must be left open for the caller.
        $this->assertIsResource($fp);

        fclose($fp);
    }

    public function testReadCsvMissingFileReturnsEmpty()
    {
        $read_rows = Dj_App_Core_Lib_Csv::readCsv($this->test_dir . '/nope.csv');

        $this->assertIsArray($read_rows);
        $this->assertEmpty($read_rows);
    }
}
