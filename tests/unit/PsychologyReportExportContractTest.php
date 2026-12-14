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

    public function testExportAuditDescriptionMatchesTheActualOutputFormat(): void
    {
        $service = new \\App\\Services\\PsychologyResultService();
        $method = new ReflectionMethod($service, 'exportActionDescription');
        self::assertSame('Mengekspor CSV', $method->invoke($service, 'CSV'));
        self::assertSame('Mengekspor Excel (XLSX)', $method->invoke($service, 'XLSX'));
        self::assertSame('Membuka tampilan cetak/PDF', $method->invoke($service, 'PRINT'));
    }

    public function testPsychologyReportsAreBuiltOnlyFromFinishedOfficialPointersAndRejectVersionMixing(): void
    {
        $source = file_get_contents(APPPATH . 'Services/PsychologyResultService.php');
        self::assertIsString($source);
        self::assertStringContainsString("->where('op.root_jadwal_id', \$jadwalId)->where('a.status', 'FINISHED')->where('rs.result_type', 'PSYCHOLOGY')", $source);
        self::assertStringContainsString('PSYCHOLOGY_VERSION_MISMATCH', $source);
        self::assertStringContainsString('psych_dimension_result', $source);
        self::assertStringContainsString('total_normalized_score', $source);
        self::assertStringContainsString('population_key_snapshot', $source);
        self::assertStringContainsString('official_result_pointer', $source);
    }

}
