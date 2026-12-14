<?php

use App\Services\ReportExportService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyReportExportContractTest extends CIUnitTestCase
{
    public function testPsychologyReportCanBePackagedAsXlsxWithoutSpreadsheetDependency(): void
    {
        if (!extension_loaded('zip')) {
            self::markTestSkipped('PHP zip extension is required.');
        }

        $report = [
            'title' => 'Hasil Psikologis',
            'subtitle' => 'Jadwal #91 · official result pointer',
            'slug' => 'hasil-psikologi-jadwal-91',
            'headers' => ['Nomor Peserta', 'Nama', 'Skor Mentah', 'Status'],
            'rows' => [['001', 'Peserta Uji', 12.5, 'FINAL']],
        ];
        $result = (new ReportExportService())->xlsxDocument($report);
        self::assertTrue($result['ok']);
        self::assertSame('hasil-psikologi-jadwal-91.xlsx', $result['data']['filename']);
        self::assertGreaterThan(800, strlen($result['data']['content']));

        $path = tempnam(sys_get_temp_dir(), 'psych-report-xlsx-');
        self::assertNotFalse($path);
        try {
            self::assertNotFalse(file_put_contents($path, $result['data']['content']));
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path) === true);
            try {
                $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
                self::assertIsString($sheet);
                self::assertStringContainsString('Nomor Peserta', $sheet);
                self::assertStringContainsString('Peserta Uji', $sheet);
                self::assertStringContainsString('12.5', $sheet);
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($path);
        }
    }
}
