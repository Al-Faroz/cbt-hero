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
                "A | KERJA | MOST | 1\nB | KERJA | LEAST | -1",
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


    public function testDocxContextCapturesTargetVersionAndPlannedSectionStructure(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . '<w:p><w:r><w:t>Instrumen: Inventori Belajar</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>Kategori: Gaya dan Kebiasaan Belajar</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>Versi: Uji (v3)</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>Model penskoran: MATRIX</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>Kode bagian: BELAJAR — tipe respons: LIKERT — rencana: 12 butir.</w:t></w:r></w:p>'
            . '</w:body></w:document>';
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xml));
        $method = new ReflectionMethod(PsychologyImportService::class, 'parseDocxContext');
        $method->setAccessible(true);
        $context = $method->invoke(new PsychologyImportService(), new DOMXPath($document));

        self::assertSame('Inventori Belajar', $context['instrument']);
        self::assertSame('Gaya dan Kebiasaan Belajar', $context['category']);
        self::assertSame('Uji', $context['version_label']);
        self::assertSame(3, $context['version_no']);
        self::assertSame('MATRIX', $context['scoring_model']);
        self::assertSame(['item_type' => 'LIKERT', 'planned_count' => 12], $context['sections']['BELAJAR']);
    }

    public function testImportValidationEnforcesCompleteDimensionAllocationAndUniqueMostLeastTuple(): void
    {
        $source = file_get_contents(APPPATH . 'Services/PsychologyImportService.php');
        self::assertIsString($source);
        self::assertStringContainsString('count($dimensionSeen) !== count($dimensions)', $source);
        self::assertStringContainsString('abs($dimensionSum - 100.0) > 0.001', $source);
        self::assertStringContainsString('$tupleKey = $tuple;', $source);
        self::assertStringContainsString("['MOST', 'LEAST', 'IGNORE']", $source);
        self::assertStringContainsString('Jumlah slot pada Bagian ', $source);
        self::assertStringContainsString('Identitas instrumen, kategori, versi, atau model penskoran DOCX tidak cocok', $source);
        $excludeStart = strpos($source, 'public function exclude(');
        $commitStart = strpos($source, 'public function commit(', $excludeStart);
        self::assertNotFalse($excludeStart);
        self::assertNotFalse($commitStart);
        $excludeSource = substr($source, $excludeStart, $commitStart - $excludeStart);
        self::assertStringContainsString('psych_instrument_version WHERE id = ? FOR UPDATE', $excludeSource);
        self::assertStringContainsString('psych_import_jobs WHERE id = ? AND psych_instrument_version_id = ? FOR UPDATE', $excludeSource);
        self::assertStringContainsString('psych_import_staging_items WHERE id = ? AND psych_import_job_id = ? FOR UPDATE', $excludeSource);
    }


    public function testDocxImporterRejectsMacroEnabledAndEmbeddedPackageContent(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-macro-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        try {
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('[Content_Types].xml',
                '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.ms-word.document.macroEnabled.main+xml"/></Types>');
            $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
            $zip->close();
            $mediaIds = [];
            $method = new ReflectionMethod(PsychologyImportService::class, 'parseOffice');
            $method->setAccessible(true);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Dokumen bermakro atau berisi objek tertanam tidak didukung.');
            $method->invokeArgs(new PsychologyImportService(), [$path, 'docx', [], &$mediaIds]);
        } finally {
            @unlink($path);
        }
    }


    public function testDocxImporterRejectsImagesInHeaderAndOtherNonStatementParts(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-header-image-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        try {
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/header1.xml',
                '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><w:p><a:blip/></w:p></w:hdr>');
            $zip->close();
            $mediaIds = [];
            $method = new ReflectionMethod(PsychologyImportService::class, 'parseOffice');
            $method->setAccessible(true);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Gambar DOCX hanya boleh ditempatkan pada kolom Pernyataan.');
            $method->invokeArgs(new PsychologyImportService(), [$path, 'docx', [], &$mediaIds]);
        } finally {
            @unlink($path);
        }
    }


    public function testDocxImporterRejectsExternalRelationshipUriWithoutTargetMode(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-external-rel-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        try {
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/_rels/document.xml.rels',
                '<Relationships><Relationship Id="rId1" Type="hyperlink" Target="https://example.invalid/resource"/></Relationships>');
            $zip->close();
            $mediaIds = [];
            $method = new ReflectionMethod(PsychologyImportService::class, 'parseOffice');
            $method->setAccessible(true);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Relasi eksternal Office tidak didukung.');
            $method->invokeArgs(new PsychologyImportService(), [$path, 'docx', [], &$mediaIds]);
        } finally {
            @unlink($path);
        }
    }

    public function testPsychologyImporterHasNoExcelParserPath(): void
    {
        $source = file_get_contents(APPPATH . 'Services/PsychologyImportService.php');
        self::assertIsString($source);
        self::assertStringNotContainsString('parseXlsx', $source);
        self::assertStringNotContainsString('columnIndex(', $source);
    }

    private function parseDocxFixtureWithImageInCell(int $imageCell): array
    {
        $headers = ['Bagian','Kode Item','Tipe Respons','Urutan','Skor Maksimum','Pernyataan','Pilihan Jawaban','Pedoman Skor','Alokasi Dimensi'];
        $values = ['A','ITEM_IMG','MOST_LEAST','1','1','Pernyataan uji','A. Opsi A' . "\n" . 'B. Opsi B','',''];
        $xmlRows = '';
        foreach ([$headers, $values] as $row) {
            $cells = '';
            foreach ($row as $index => $cell) {
                $text = '<w:p><w:r><w:t>' . htmlspecialchars($cell, ENT_XML1) . '</w:t></w:r></w:p>';
                if ($row === $values && $index === 5) {
                    $text = '<w:p><w:pPr><w:bidi/></w:pPr><w:r><w:rPr><w:b/><w:i/><w:u w:val="single"/></w:rPr>'
                        . '<w:t>' . htmlspecialchars($cell, ENT_XML1) . '</w:t></w:r></w:p>';
                    $text .= '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Data tabel</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';
                }
                if ($row === $values && $index === 7) {
                    $text = '<w:p/><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Kode Opsi</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>Kode Dimensi</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>Peran</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>Poin</w:t></w:r></w:p></w:tc></w:tr>'
                        . '<w:tr><w:tc><w:p><w:r><w:t>A</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>DIM_TEST</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>LEAST</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>-1</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';
                }
                if ($row === $values && $index === 8) {
                    $text = '<w:p/><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Kode Dimensi</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>Bobot (%)</w:t></w:r></w:p></w:tc></w:tr>'
                        . '<w:tr><w:tc><w:p><w:r><w:t>DIM_TEST</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:p><w:r><w:t>100</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';
                }
                if ($row === $values && $index === $imageCell) {
                    $text .= '<w:p><w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic>'
                        . '<pic:blipFill><a:blip r:embed="rId1"/></pic:blipFill>'
                        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
                }
                $cells .= '<w:tc>' . $text . '</w:tc>';
            }
            $xmlRows .= '<w:tr>' . $cells . '</w:tr>';
        }
        $document = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<w:body><w:tbl>' . $xmlRows . '</w:tbl></w:body></w:document>';
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-image-');
        self::assertNotFalse($path);
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/document.xml', $document);
            $zip->close();
            self::assertTrue($zip->open($path) === true);
            try {
                $method = new ReflectionMethod(PsychologyImportService::class, 'parseDocx');
                $method->setAccessible(true);
                return $method->invoke(new PsychologyImportService(), $zip, ['rId1' => 123]);
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($path);
        }
    }

    public function testDocxImageInQuestionStatementBecomesMediaReferenceToken(): void
    {
        $parsed = $this->parseDocxFixtureWithImageInCell(5);
        self::assertCount(1, $parsed);
        self::assertStringContainsString('[[media:123]]', $parsed[0]['payload']['content_html']);
        self::assertStringContainsString('<strong><em><u>', $parsed[0]['payload']['content_html']);
        self::assertStringContainsString('dir="rtl"', $parsed[0]['payload']['content_html']);
        self::assertStringContainsString('<table><tbody>', $parsed[0]['payload']['content_html']);
        self::assertStringContainsString('Data tabel', $parsed[0]['payload']['content_html']);
        self::assertSame('MOST_LEAST', $parsed[0]['payload']['item_type']);
        self::assertSame('LEAST', $parsed[0]['payload']['score_map'][0]['response_role']);
        self::assertSame(-1.0, $parsed[0]['payload']['score_map'][0]['points']);
        self::assertSame('DIM_TEST', $parsed[0]['payload']['dimension_map'][0]['dimension_code']);
        self::assertSame(100.0, $parsed[0]['payload']['dimension_map'][0]['weight_percent']);
    }

    public function testDocxImageInOptionCellIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gambar DOCX hanya boleh ditempatkan pada kolom Pernyataan.');
        $this->parseDocxFixtureWithImageInCell(6);
    }

    public function testDocxImporterRejectsCorruptZip(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'psych-corrupt-docx-');
        self::assertNotFalse($path);
        self::assertNotFalse(file_put_contents($path, 'not a DOCX archive'));
        $mediaIds = [];
        try {
            $method = new ReflectionMethod(PsychologyImportService::class, 'parseOffice');
            $method->setAccessible(true);
            $method->invokeArgs(new PsychologyImportService(), [$path, 'docx', [], &$mediaIds]);
            self::fail('Arsip DOCX yang rusak harus ditolak.');
        } catch (RuntimeException $exception) {
            self::assertNotSame('', $exception->getMessage());
        } finally {
            @unlink($path);
        }
    }

    public function testDocxImageExtractionRejectsMoreThanTwentyImages(): void
    {
        $blips = '';
        for ($index = 1; $index <= 21; $index++) {
            $blips .= '<a:blip r:embed="rId' . $index . '"/>';
        }
        $document = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<w:body><w:p>' . $blips . '</w:p></w:body></w:document>';
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-image-count-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        try {
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/document.xml', $document);
            $zip->close();
            self::assertTrue($zip->open($path) === true);
            try {
                $mediaIds = [];
                $method = new ReflectionMethod(PsychologyImportService::class, 'extractDocxImages');
                $method->setAccessible(true);
                $method->invokeArgs(new PsychologyImportService(), [$zip, [], &$mediaIds]);
            } finally {
                $zip->close();
            }
            self::fail('Dokumen dengan lebih dari 20 gambar harus ditolak.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Maksimal 20 gambar', $exception->getMessage());
        } finally {
            @unlink($path);
        }
    }

    public function testDocxImageExtractionRejectsAnImageLargerThanFiveMegabytes(): void
    {
        $document = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<w:body><w:p><a:blip r:embed="rId1"/></w:p></w:body></w:document>';
        $relationships = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>'
            . '</Relationships>';
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-image-size-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        try {
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/document.xml', $document);
            $zip->addFromString('word/_rels/document.xml.rels', $relationships);
            $zip->addFromString('word/media/image1.png', str_repeat('A', 5 * 1024 * 1024 + 1));
            $zip->close();
            self::assertTrue($zip->open($path) === true);
            try {
                $mediaIds = [];
                $method = new ReflectionMethod(PsychologyImportService::class, 'extractDocxImages');
                $method->setAccessible(true);
                $method->invokeArgs(new PsychologyImportService(), [$zip, [], &$mediaIds]);
            } finally {
                $zip->close();
            }
            self::fail('Gambar di atas 5 MB harus ditolak.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Setiap gambar maksimal 5 MB', $exception->getMessage());
        } finally {
            @unlink($path);
        }
    }

}
