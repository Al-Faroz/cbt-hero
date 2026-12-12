<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Source-level regression guards for Batch 5G integration boundaries.
 *
 * Behavioral database/concurrency acceptance is covered separately by the
 * MariaDB/OP integration workflows; these guards prevent key dispatch and
 * frozen-contract checks from silently disappearing.
 */
final class Batch5gIntegrationContractTest extends CIUnitTestCase
{
    private function source(string $path): string
    {
        $source = file_get_contents(APPPATH . $path);
        self::assertIsString($source);
        return $source;
    }

    public function testStartAndResumeLockRootScheduleBeforeChildAttemptWork(): void
    {
        foreach (['Services/AttemptStartService.php', 'Services/AttemptResumeService.php'] as $path) {
            $source = $this->source($path);
            self::assertStringContainsString('results_finalized_at', $source);
            self::assertStringContainsString('FOR UPDATE', $source);
            self::assertStringContainsString('RESULT_ALREADY_FINAL', $source);
        }
    }

    public function testFinalizationAndRescoreAggregateOnlyTheRootAttemptGroup(): void
    {
        foreach (['Services/ResultFinalizationService.php', 'Services/RescoreService.php'] as $path) {
            $source = $this->source($path);
            self::assertStringContainsString("where('a.root_jadwal_id', \$jadwalId)", $source);
            self::assertStringContainsString('PSYCHOLOGY_VERSION_MISMATCH', $source);
        }
    }

    public function testManualCorrectionLocksRootAndRejectsPsychologyVersionMismatch(): void
    {
        $source = $this->source('Services/ManualOverrideService.php');
        self::assertStringContainsString('root_jadwal_id', $source);
        self::assertStringContainsString('FOR UPDATE', $source);
        self::assertStringContainsString('PSYCHOLOGY_VERSION_MISMATCH', $source);
        self::assertStringContainsString('RESULT_ALREADY_FINAL', $source);
    }

    public function testAnswerSyncRejectsMutationIdReuseWithDifferentPayloadFingerprint(): void
    {
        $source = $this->source('Services/AnswerSyncService.php');
        self::assertStringContainsString('payload_hash', $source);
        self::assertStringContainsString('IDEMPOTENCY_CONFLICT', $source);
        self::assertStringContainsString('hash_equals($storedPayloadHash, $payloadHash)', $source);
    }

    public function testAcademicScoringAndLiveScoringUseFrozenAssignmentRevisionAndWeight(): void
    {
        $academic = $this->source('Services/AcademicScoringService.php');
        $live = $this->source('Services/LiveScoringService.php');
        self::assertStringContainsString('sr.id = pai.soal_revision_id', $academic);
        self::assertStringContainsString('metadata_json', $academic);
        self::assertStringContainsString('pai.soal_revision_id', $live);
        self::assertStringContainsString('weight_percent', $live);
    }

    public function testPsychologyDimensionLabelsAreReadFromVersionAndResultSnapshots(): void
    {
        $instrument = $this->source('Services/PsychologyInstrumentService.php');
        $snapshot = $this->source('Services/ResultSnapshotService.php');
        $results = $this->source('Services/PsychologyResultService.php');
        self::assertStringContainsString('dimension_code_snapshot', $instrument);
        self::assertStringContainsString('dimension_name_snapshot', $snapshot);
        self::assertStringContainsString('dimension_code_snapshot', $results);
        self::assertStringContainsString('VERSION_MISMATCH', $results);
    }

    public function testOperationalAccessAndAcademicResultVisibilityDoNotStalePreparation(): void
    {
        $academic = $this->source('Services/PreparationService.php');
        $psychology = $this->source('Services/PsychologyPreparationService.php');
        $academicStart = strpos($academic, 'private function scheduleFingerprint');
        $psychologyStart = strpos($psychology, 'private function scheduleFingerprint');
        self::assertNotFalse($academicStart);
        self::assertNotFalse($psychologyStart);
        $academicMethod = substr($academic, $academicStart, strpos($academic, 'private function context', $academicStart) - $academicStart);
        $psychologyMethod = substr($psychology, $psychologyStart, strpos($psychology, 'private function participantFingerprint', $psychologyStart) - $psychologyStart);
        self::assertStringNotContainsString('access_state', $academicMethod);
        self::assertStringNotContainsString('tampilkan_nilai_saat_selesai', $academicMethod);
        self::assertStringNotContainsString('access_state', $psychologyMethod);
    }

    public function testRequiredExambroFailsClosedUntilServerProofVerifierExists(): void
    {
        $start = $this->source('Services/AttemptStartService.php');
        $resume = $this->source('Services/AttemptResumeService.php');
        self::assertStringContainsString('EXAM_BROWSER_VERIFIER_UNAVAILABLE', $start);
        self::assertStringContainsString('EXAM_BROWSER_VERIFIER_UNAVAILABLE', $resume);
    }

    public function testParticipantDiscoveryUsesTheMatchingDomainPreparationGate(): void
    {
        $source = $this->source('Services/ParticipantExamDiscoveryService.php');
        self::assertStringContainsString('new PsychologyPreparationService()', $source);
        self::assertStringContainsString('new PreparationService()', $source);
        self::assertStringContainsString('readyAssignmentForStart', $source);
    }

    public function testPsychologyResultPageAndAdjustmentHistoryRemainProtectedAndPrivate(): void
    {
        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        $page = $this->source('Controllers/Manager/Psychology/ResultController.php');
        self::assertIsString($routes);
        self::assertStringContainsString("scoring/responses/(:num)/history", $routes);
        self::assertStringContainsString('master.exam.manage,api', $routes);
        self::assertStringContainsString('no-store, private', $page);
    }
}
