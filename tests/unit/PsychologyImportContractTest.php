<?php

use App\Services\PsychologyImportService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Focused acceptance contract for the Psychology V1 Word importer.
 */
final class PsychologyImportContractTest extends CIUnitTestCase
{
    public function testPsychologyV1OnlyOffersDocxAndUsesHumanReadableHeaders(): void
    {
        $service = new PsychologyImportService();
        self::assertFalse($service->template('xlsx')['ok']);
        $result = $service->template('docx');
        self::assertTrue($result['ok']);
        self::assertSame('template_import_instrumen_psikologi.docx', $result['data']['filename']);

        $path = tempnam(sys_get_temp_dir(), 'psych-docx-test-');
        self::assertNotFalse($path);
        try {
            self::assertSame(true, file_put_contents($path, $result['data']['content']) !== false);
            $zip = new ZipArchive();
            self::assertSame(true, $zip->open($path) === true);
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            self::assertIsString($xml);
            foreach (['Bagian', 'Kode Item', 'Tipe Respons', 'Pernyataan', 'Pilihan Jawaban', 'Pedoman Skor', 'Alokasi Dimensi'] as $header) {
                self::assertStringContainsString($header, $xml);
            }
            self::assertStringNotContainsString('_json', $xml);
        } finally {
            @unlink($path);
        }
    }

    public function testDocxParserBuildsStructuredOptionsAndDimensionCodes(): void
    {
        $rows = [
            ['Bagian','Kode Item','Tipe Respons','Urutan','Skor Maksimum','Pernyataan','Pilihan Jawaban','Pedoman Skor','Alokasi Dimensi'],
            ['A','ITEM_001','MOST_LEAST','1','2','Pilih pernyataan yang paling menggambarkan diri Anda.',
                "A. Saya teliti\nB. Saya kreatif",
                "A | KERJA | MOST | 1\nA | KERJA | LEAST | 0\nB | KERJA | MOST | 1\nB | KERJA | LEAST | 0",
                "KERJA | 100"],
        ];
        $xmlRows = '';
        foreach ($rows as $row) {
            $cells = '';
            foreach ($row as $cell) {
                $paragraphs = '';
                foreach (explode("\n", $cell) as $line) {
                    $paragraphs .= '<w:p><w:r><w:t>' . htmlspecialchars($line, ENT_XML1) . '</w:t></w:r></w:p>';
                }
                $cells .= '<w:tc>' . $paragraphs . '</w:tc>';
            }
            $xmlRows .= '<w:tr>' . $cells . '</w:tr>';
        }
        $document = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl>' . $xmlRows . '</w:tbl></w:body></w:document>';
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-fixture-');
        self::assertNotFalse($path);
        try {
            $zip = new ZipArchive();
            self::assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/document.xml', $document);
            $zip->close();
            self::assertSame(true, $zip->open($path) === true);
            $method = new ReflectionMethod(PsychologyImportService::class, 'parseDocx');
            $method->setAccessible(true);
            $parsed = $method->invoke(new PsychologyImportService(), $zip);
            $zip->close();

            self::assertCount(1, $parsed);
            self::assertSame('MOST_LEAST', $parsed[0]['payload']['item_type']);
            self::assertCount(2, $parsed[0]['payload']['options']);
            self::assertSame('KERJA', $parsed[0]['payload']['score_map'][0]['dimension_code']);
            self::assertSame('KERJA', $parsed[0]['payload']['dimension_map'][0]['dimension_code']);
        } finally {
            @unlink($path);
        }
    }

    public function testImporterKeepsMostLeastRolesAndSingleFingerprintInvalidationContract(): void
    {
        $importer = file_get_contents(APPPATH . 'Services/PsychologyImportService.php');
        $instrument = file_get_contents(APPPATH . 'Services/PsychologyInstrumentService.php');
        self::assertIsString($importer);
        self::assertIsString($instrument);
        self::assertStringContainsString("['MOST', 'LEAST', 'IGNORE']", $importer);
        self::assertStringContainsString('createItem($versionId, $itemPayload, $actor, false)', $importer);
        self::assertStringContainsString('bool $refreshFingerprint = true', $instrument);
        self::assertStringContainsString('if ($refreshFingerprint) $this->refreshDraftFingerprint', $instrument);
    }
    public function testDiscardImportPreservesMediaReferencedByPsychologyStagingRows(): void
    {
        $source = file_get_contents(APPPATH . 'Services/QuestionMediaService.php');
        self::assertIsString($source);
        self::assertSame(2, substr_count(
            $source,
            "\$db->table('psych_import_staging_items')->like('payload_json', \$token, 'both')->countAllResults()"
        ));
        self::assertSame(2, substr_count($source, '|| $psychStagingRefs > 0'));
    }

    public function testDocxImageExtractionIsBoundedAndRestrictedToQuestionStatement(): void
    {
        $source = file_get_contents(APPPATH . 'Services/PsychologyImportService.php');
        self::assertIsString($source);
        self::assertStringContainsString('Maksimal 20 gambar dalam satu dokumen.', $source);
        self::assertStringContainsString('Setiap gambar maksimal 5 MB.', $source);
        self::assertStringContainsString('Total ukuran gambar maksimal 10 MB.', $source);
        self::assertStringContainsString('Gambar DOCX hanya boleh ditempatkan pada kolom Pernyataan.', $source);
        self::assertStringContainsString('discardMediaIds($mediaIds)', $source);
        self::assertStringContainsString('importImage($bytes', $source);
    }

}
