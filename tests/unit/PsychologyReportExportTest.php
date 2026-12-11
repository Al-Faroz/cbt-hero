<?php

use App\Services\PsychologyResultService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyReportExportTest extends CIUnitTestCase
{
    public function testReportDatasetAndExcelDimensionCapacityAreBounded(): void
    {
        $service = new PsychologyResultService();
        $reflection = new ReflectionClass($service);
        $this->assertSame(10000, $reflection->getConstant('MAX_INDEX_ROWS'));
        $this->assertSame(10000, $reflection->getConstant('MAX_PENDING_SCORING_ROWS'));
        $this->assertSame(50000, $reflection->getConstant('MAX_EXPORT_ROWS'));
        $this->assertSame(10000, $reflection->getConstant('MAX_EXPORT_DIMENSION_SCORE_ROWS_PER_PAGE'));
        $this->assertSame(16384, $reflection->getConstant('MAX_CSV_COLUMNS'));

        $pageSize = new ReflectionMethod($service, 'exportPageSize');
        $this->assertSame(200, $pageSize->invoke($service, 0));
        $this->assertSame(200, $pageSize->invoke($service, 50));
        $this->assertSame(100, $pageSize->invoke($service, 100));
        $this->assertSame(1, $pageSize->invoke($service, 10000));
        $this->assertSame(1, $pageSize->invoke($service, 20000));

        $csvWidth = new ReflectionMethod($service, 'csvColumnCountFits');
        $this->assertTrue($csvWidth->invoke($service, 4092));
        $this->assertFalse($csvWidth->invoke($service, 4093));
        $this->assertFalse($csvWidth->invoke($service, -1));

        $fits = new ReflectionMethod($service, 'excelDimensionRowCountFits');
        $this->assertTrue($fits->invoke($service, 4999, 20));
        $this->assertFalse($fits->invoke($service, 5000, 20));
        $this->assertTrue($fits->invoke($service, 0, 100));
        $this->assertFalse($fits->invoke($service, -1, 1));
    }

    public function testExportRejectsMissingOrUnexpectedDimensionResultRows(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'hasCompleteDimensionResultCoverage');
        $dimensions = [['id' => 11], ['id' => 12]];
        $complete = [
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11],
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 12],
            ['result_snapshot_id' => 102, 'psych_dimension_id' => 11],
            ['result_snapshot_id' => 102, 'psych_dimension_id' => 12],
        ];

        $this->assertTrue($method->invoke($service, [101, 102], $dimensions, $complete));
        $this->assertFalse($method->invoke($service, [101, 102], $dimensions, array_slice($complete, 0, 3)));
        $this->assertFalse($method->invoke($service, [101], $dimensions, [
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11],
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 99],
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, [
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11],
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11],
        ]));
        $this->assertTrue($method->invoke($service, [101], [], []));
    }

    public function testCompleteSnapshotTotalsMustMatchDimensionRawScoreSum(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'hasCompleteDimensionResultCoverage');
        $dimensions = [['id' => 11], ['id' => 12]];
        $rows = [
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11, 'dimension_code_snapshot' => 'D11', 'dimension_name_snapshot' => 'Dimensi 11', 'sort_order' => 1, 'raw_score' => '30.0000', 'normalized_score' => null, 'category' => null, 'interpretation' => null],
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 12, 'dimension_code_snapshot' => 'D12', 'dimension_name_snapshot' => 'Dimensi 12', 'sort_order' => 2, 'raw_score' => '50.0000', 'normalized_score' => null, 'category' => null, 'interpretation' => null],
        ];
        $snapshot = [[
            'result_snapshot_id' => 101, 'scoring_status' => 'COMPLETE',
            'final_score' => '80.0000', 'total_raw_score' => '80.0000', 'total_max_score' => '100.0000',
            'dimensions_json' => json_encode([
                ['psych_dimension_id' => 11, 'code' => 'D11', 'name' => 'Dimensi 11', 'raw_score' => 30, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 1],
                ['psych_dimension_id' => 12, 'code' => 'D12', 'name' => 'Dimensi 12', 'raw_score' => 50, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 2],
            ]),
            'normalization_status' => 'NOT_CONFIGURED', 'normalization_formula' => null,
            'total_normalized_score' => null, 'norm_status' => 'NO_MATCH',
            'population_key_snapshot' => 'GRADE_7', 'total_norm_category' => null,
        ]];

        $this->assertTrue($method->invoke($service, [101], $dimensions, $rows, $snapshot));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot[0], ['final_score' => '81.0000']),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot[0], ['total_raw_score' => null]),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot[0], ['total_max_score' => '70.0000']),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, [
            array_replace($rows[0], ['raw_score' => '29.0000']), $rows[1],
        ], $snapshot));
        $this->assertTrue($method->invoke($service, [101], $dimensions, $rows, [[
            'result_snapshot_id' => 101, 'scoring_status' => 'IN_PROCESS', 'final_score' => null,
        ]]));
    }

    public function testExportValidatesNormalizationAndNormStatusWithoutRejectingLegitimateNulls(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'hasCompleteDimensionResultCoverage');
        $dimensions = [['id' => 11], ['id' => 12]];
        $rows = [
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 11, 'dimension_code_snapshot' => 'D11', 'dimension_name_snapshot' => 'Dimensi 11', 'sort_order' => 1, 'raw_score' => 30, 'normalized_score' => 60, 'category' => 'SEDANG', 'interpretation' => 'Interpretasi sedang'],
            ['result_snapshot_id' => 101, 'psych_dimension_id' => 12, 'dimension_code_snapshot' => 'D12', 'dimension_name_snapshot' => 'Dimensi 12', 'sort_order' => 2, 'raw_score' => 20, 'normalized_score' => null, 'category' => null, 'interpretation' => null],
        ];
        $snapshot = [
            'result_snapshot_id' => 101, 'scoring_status' => 'COMPLETE',
            'final_score' => 50, 'total_raw_score' => 50, 'total_max_score' => 100,
            'dimensions_json' => json_encode([
                ['psych_dimension_id' => 11, 'code' => 'D11', 'name' => 'Dimensi 11', 'raw_score' => 30, 'normalized_score' => 60, 'category' => 'SEDANG', 'interpretation' => 'Interpretasi sedang', 'sort_order' => 1],
                ['psych_dimension_id' => 12, 'code' => 'D12', 'name' => 'Dimensi 12', 'raw_score' => 20, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 2],
            ]),
            'normalization_status' => 'APPLIED', 'normalization_formula' => 'PERCENT_OF_MAX',
            'total_normalized_score' => 50, 'norm_status' => 'PARTIAL',
            'population_key_snapshot' => 'GRADE_7', 'total_norm_category' => null,
        ];

        $this->assertTrue($method->invoke($service, [101], $dimensions, $rows, [$snapshot]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot, ['total_normalized_score' => 49]),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, [
            array_replace($rows[0], ['normalized_score' => 101]), $rows[1],
        ], [$snapshot]));
        $mismatchedPayload = array_replace($snapshot, [
            'dimensions_json' => json_encode([
                ['psych_dimension_id' => 11, 'code' => 'D11', 'name' => 'Dimensi 11', 'raw_score' => 29, 'normalized_score' => 60, 'category' => 'SEDANG', 'interpretation' => 'Interpretasi sedang', 'sort_order' => 1],
                ['psych_dimension_id' => 12, 'code' => 'D12', 'name' => 'Dimensi 12', 'raw_score' => 20, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 2],
            ]),
        ]);
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [$mismatchedPayload]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot, ['normalization_status' => 'NOT_CONFIGURED']),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot, ['norm_status' => 'NO_MATCH']),
        ]));
        $this->assertFalse($method->invoke($service, [101], $dimensions, $rows, [
            array_replace($snapshot, ['norm_status' => 'POPULATION_KEY_MISSING']),
        ]));

        $noNormalization = array_replace($snapshot, [
            'normalization_status' => 'NOT_CONFIGURED', 'normalization_formula' => null,
            'total_normalized_score' => null, 'norm_status' => 'NO_MATCH',
            'population_key_snapshot' => 'GRADE_7',
            'dimensions_json' => json_encode([
                ['psych_dimension_id' => 11, 'code' => 'D11', 'name' => 'Dimensi 11', 'raw_score' => 30, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 1],
                ['psych_dimension_id' => 12, 'code' => 'D12', 'name' => 'Dimensi 12', 'raw_score' => 20, 'normalized_score' => null, 'category' => null, 'interpretation' => null, 'sort_order' => 2],
            ]),
        ]);
        $unconfiguredRows = [
            array_replace($rows[0], ['normalized_score' => null, 'category' => null, 'interpretation' => null]),
            $rows[1],
        ];
        $this->assertTrue($method->invoke($service, [101], $dimensions, $unconfiguredRows, [$noNormalization]));
        $missingPopulation = array_replace($noNormalization, [
            'norm_status' => 'POPULATION_KEY_MISSING', 'population_key_snapshot' => null,
        ]);
        $this->assertTrue($method->invoke($service, [101], $dimensions, $unconfiguredRows, [$missingPopulation]));
    }

    public function testExportKeysetCursorPreservesNullAndNonNullParticipantNumberOrder(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'applyPsychologyExportCursor');
        $db = \Config\Database::connect();

        $nullCursor = $db->table('official_result_pointer AS op')
            ->join('attempt AS a', 'a.id = op.attempt_id', 'left');
        $method->invoke($service, $nullCursor, ['rombel' => 'VII-A', 'nomor_peserta' => null, 'pointer_id' => 100]);
        $nullSql = $nullCursor->getCompiledSelect();
        $this->assertStringContainsString('a.nomor_peserta_snapshot IS NOT NULL', $nullSql);
        $this->assertStringContainsString('op`.`id` > 100', $nullSql);
        $this->assertStringContainsString('a`.`rombel_snapshot` >', $nullSql);

        $numberCursor = $db->table('official_result_pointer AS op')
            ->join('attempt AS a', 'a.id = op.attempt_id', 'left');
        $method->invoke($service, $numberCursor, ['rombel' => 'VII-A', 'nomor_peserta' => '007', 'pointer_id' => 101]);
        $numberSql = $numberCursor->getCompiledSelect();
        $this->assertStringContainsString('a`.`nomor_peserta_snapshot` >', $numberSql);
        $this->assertStringContainsString('op`.`id` > 101', $numberSql);
    }

    public function testNumericOrBlankKeepsNullAndNumericTypesDistinct(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'numericOrBlank');

        $this->assertSame('', $method->invoke($service, null));
        $this->assertSame('', $method->invoke($service, ''));
        $this->assertSame(12, $method->invoke($service, '12'));
        $this->assertSame(12.5, $method->invoke($service, '12.5'));
        $this->assertSame('', $method->invoke($service, 'INF'));
    }

    public function testOfficialPointerRelationRequiresMatchingAttemptAndSnapshot(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'isPointerRelationConsistent');
        $valid = [
            'attempt_id' => 81, 'matched_attempt_id' => 81, 'attempt_root_jadwal_id' => 9,
            'result_snapshot_id' => 101, 'matched_snapshot_id' => 101,
            'snapshot_attempt_id' => 81, 'snapshot_result_type' => 'PSYCHOLOGY',
        ];
        $this->assertTrue($method->invoke($service, $valid, 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['attempt_root_jadwal_id' => 10]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['matched_snapshot_id' => null]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['snapshot_attempt_id' => 82]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['snapshot_result_type' => 'ACADEMIC']), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['matched_attempt_id' => null]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['matched_snapshot_id' => null]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['snapshot_attempt_id' => null]), 9));
    }

    public function testPsychologySnapshotRequiresFinishedAttemptAndConsistentMembershipAndSchedule(): void
    {
        $service = new \App\Services\ResultSnapshotService();
        $method = new ReflectionMethod($service, 'isAttemptContextConsistent');
        $valid = [
            'attempt_id' => 81, 'attempt_status' => 'FINISHED', 'attempt_participant_id' => 12,
            'attempt_membership_id' => 71, 'root_jadwal_id' => 9, 'jadwal_id' => 10,
            'root_schedule_type' => 'MAIN', 'root_parent_id' => null, 'root_kegiatan_id' => 4,
            'attempt_kegiatan_id' => 4, 'attempt_parent_id' => 9,
            'membership_participant_id' => 12, 'membership_kegiatan_id' => 4,
        ];
        $attempt = ['jadwal_id' => 10, 'root_jadwal_id' => 9, 'peserta_kegiatan_id' => 71, 'psych_instrument_id' => null];
        $this->assertTrue($method->invoke($service, $valid, $attempt));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['attempt_status' => 'SUPERSEDED']), $attempt));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['membership_participant_id' => 13]), $attempt));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['membership_kegiatan_id' => 5]), $attempt));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['attempt_parent_id' => 8]), $attempt));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['attempt_kegiatan_id' => 5]), $attempt));
    }

    public function testOfficialPointerMustMatchAttemptParticipantAndRootActivityMembership(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'isPointerMembershipConsistent');
        $valid = [
            'pointer_membership_id' => 71,
            'attempt_membership_id' => 71,
            'membership_participant_id' => 12,
            'attempt_participant_id' => 12,
            'membership_kegiatan_id' => 9,
        ];

        $this->assertTrue($method->invoke($service, $valid, 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['pointer_membership_id' => 72]), 9));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['membership_participant_id' => 13]), 9));
        $this->assertFalse($method->invoke($service, $valid, 10));
        $this->assertFalse($method->invoke($service, array_replace($valid, ['membership_participant_id' => null]), 9));
    }

    public function testPendingScoringCannotBeLabeledFinal(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'resultStatusLabel');

        $this->assertSame('PENDING_MANUAL', $method->invoke($service, 'PENDING_MANUAL', true));
        $this->assertSame('SCORE_MISSING', $method->invoke($service, 'SCORE_MISSING', true));
        $this->assertSame('PROVISIONAL', $method->invoke($service, 'COMPLETE', false));
        $this->assertSame('FINAL', $method->invoke($service, 'COMPLETE', true));
    }

    public function testNormalizedScoresRequireAppliedPercentOfMaxAndStayWithinRange(): void
    {
        $service = new PsychologyResultService();
        $applied = new ReflectionMethod($service, 'isNormalizationApplied');
        $normalized = new ReflectionMethod($service, 'normalizedScoreOrNull');

        $validPayload = ['normalization_status' => 'APPLIED', 'normalization_formula' => 'PERCENT_OF_MAX'];
        $this->assertTrue($applied->invoke($service, $validPayload));
        $this->assertFalse($applied->invoke($service, ['normalization_status' => 'APPLIED', 'normalization_formula' => 'RAW']));
        $this->assertFalse($applied->invoke($service, ['normalization_status' => 'NOT_CONFIGURED', 'normalization_formula' => 'PERCENT_OF_MAX']));
        $this->assertSame(0.0, $normalized->invoke($service, 0));
        $this->assertSame(100.0, $normalized->invoke($service, 100));
        $this->assertNull($normalized->invoke($service, -0.1));
        $this->assertNull($normalized->invoke($service, 100.1));
        $this->assertNull($normalized->invoke($service, 'INF'));
        $this->assertNull($normalized->invoke($service, null));
    }

    public function testOfficialPointerMustTargetLatestFinishedAttemptAndSnapshotVersion(): void
    {
        $service = new PsychologyResultService();
        $attemptMethod = new ReflectionMethod($service, 'isPointerAttemptLatest');
        $snapshotMethod = new ReflectionMethod($service, 'isPointerSnapshotLatest');

        $valid = [
            'attempt_id' => 91, 'latest_finished_attempt_id' => 91,
            'snapshot_version' => 4, 'latest_snapshot_version' => 4,
        ];
        $this->assertTrue($attemptMethod->invoke($service, $valid));
        $this->assertTrue($snapshotMethod->invoke($service, $valid));
        $this->assertFalse($attemptMethod->invoke($service, array_replace($valid, ['latest_finished_attempt_id' => 92])));
        $this->assertFalse($snapshotMethod->invoke($service, array_replace($valid, ['latest_snapshot_version' => 5])));
        $this->assertFalse($attemptMethod->invoke($service, array_replace($valid, ['latest_finished_attempt_id' => null])));
        $this->assertFalse($snapshotMethod->invoke($service, array_replace($valid, ['latest_snapshot_version' => null])));
    }

    public function testFinalizationStateMustMatchRootScheduleTimestamp(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'isFinalizationStateConsistent');

        $final = [
            'is_final' => 1, 'scoring_status' => 'COMPLETE', 'final_score' => 80,
            'finalized_at' => '2026-12-10 10:00:00',
        ];
        $this->assertTrue($method->invoke($service, $final, '2026-12-10 10:00:00'));
        $this->assertFalse($method->invoke($service, $final, '2026-12-10 10:01:00'));
        $this->assertFalse($method->invoke($service, $final, null));

        $provisional = [
            'is_final' => 0, 'scoring_status' => 'COMPLETE', 'final_score' => 60,
            'finalized_at' => null,
        ];
        $this->assertTrue($method->invoke($service, $provisional, null));
        $this->assertFalse($method->invoke($service, $provisional, '2026-12-10 10:00:00'));
        $this->assertFalse($method->invoke($service, array_replace($final, ['scoring_status' => 'PENDING_MANUAL']), '2026-12-10 10:00:00'));
    }

    public function testSnapshotExportPayloadUsesOnlySelectedReportFields(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'snapshotExportPayload');
        $payload = $method->invoke($service, [
            'normalization_status' => 'APPLIED',
            'normalization_formula' => 'PERCENT_OF_MAX',
            'total_normalized_score' => '82.5',
            'population_key_snapshot' => 'GRADE_7',
            'total_norm_category' => 'HIGH',
            'total_norm_interpretation' => 'Interpretasi total',
        ]);

        $this->assertSame('APPLIED', $payload['normalization_status']);
        $this->assertSame('PERCENT_OF_MAX', $payload['normalization_formula']);
        $this->assertSame('82.5', $payload['total_normalized_score']);
        $this->assertSame('GRADE_7', $payload['population_key_snapshot']);
        $this->assertSame('HIGH', $payload['total_norm']['category']);
        $this->assertSame('Interpretasi total', $payload['total_norm']['interpretation']);
        $this->assertNull($method->invoke($service, [])['normalization_status']);
    }

    public function testDescriptiveStatisticsIgnoresMissingValuesInsteadOfCountingThemAsZero(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'descriptiveStatistics');

        $stats = $method->invoke($service, [null, '', 'not-a-score', '10', 20]);

        $this->assertSame(2, $stats['count']);
        $this->assertSame(15.0, $stats['mean']);
        $this->assertSame(15.0, $stats['median']);
        $this->assertSame(10.0, $stats['min']);
        $this->assertSame(20.0, $stats['max']);
    }

    public function testWorksheetWritesNumbersAsNumericCellsAndEscapesText(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'psychologyWorksheetXml');
        $xml = $method->invoke($service, [
            ['Nama', 'Skor', 'Catatan'],
            ['Siswa', 42.5, '=HYPERLINK("https://example.invalid")'],
            ['Kosong', '', null],
        ]);

        $this->assertStringContainsString('<c r="B2"><v>42.5</v></c>', $xml);
        $this->assertStringContainsString('t="inlineStr"', $xml);
        $safe = new ReflectionMethod($service, 'csvSafe');
        $this->assertSame("'=HYPERLINK(\"https://example.invalid\")", $safe->invoke($service, '=HYPERLINK("https://example.invalid")'));
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringNotContainsString('r="B3"', $xml);
    }

    public function testWorksheetWriterAcceptsLazyGeneratorRows(): void
    {
        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'writePsychologyWorksheet');
        $path = tempnam(sys_get_temp_dir(), 'psych_xlsx_stream_test_');
        $this->assertNotFalse($path);
        $handle = fopen($path, 'wb');
        $rows = (static function (): Generator {
            yield ['Nama', 'Skor'];
            yield ['Peserta A', 70];
            yield ['Peserta B', 85];
        })();

        try {
            $method->invoke($service, $handle, $rows);
            fclose($handle);
            $xml = file_get_contents($path);
            $this->assertStringContainsString('Peserta A', (string) $xml);
            $this->assertStringContainsString('<c r="B3"><v>85</v></c>', (string) $xml);
            $this->assertStringContainsString('autoFilter ref="A1:B3"', (string) $xml);
        } finally {
            if (is_resource($handle)) fclose($handle);
            @unlink($path);
        }
    }

    public function testWorkbookContainsSeparateSummaryAndDimensionSheets(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP zip extension is not installed.');
        }

        $service = new PsychologyResultService();
        $method = new ReflectionMethod($service, 'buildPsychologyWorkbook');
        $bytes = $method->invoke($service, [
            ['name' => 'Ringkasan', 'rows' => [['Nama', 'Skor'], ['Siswa', 80]]],
            ['name' => 'Dimensi', 'rows' => [['Nama', 'Dimensi'], ['Siswa', 'Minat']]],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'psych_xlsx_test_');
        $this->assertNotFalse($path);
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        try {
            $this->assertSame(true, $zip->open($path));
            $workbook = $zip->getFromName('xl/workbook.xml');
            $summary = $zip->getFromName('xl/worksheets/sheet1.xml');
            $dimensions = $zip->getFromName('xl/worksheets/sheet2.xml');
            $this->assertStringContainsString('Ringkasan', (string) $workbook);
            $this->assertStringContainsString('Dimensi', (string) $workbook);
            $this->assertStringContainsString('<v>80</v>', (string) $summary);
            $this->assertStringContainsString('Minat', (string) $dimensions);
        } finally {
            $zip->close();
            @unlink($path);
        }
    }
}
