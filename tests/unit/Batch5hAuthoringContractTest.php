<?php

use App\Services\PsychologyPreparationService;
use App\Services\PsychologyInstrumentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Source-level acceptance guards for the Batch 5H authoring and population contract.
 * MariaDB migration/runtime behavior is covered by the disposable DB workflows.
 */
final class Batch5hAuthoringContractTest extends CIUnitTestCase
{
    private function source(string $path): string
    {
        $source = file_get_contents(APPPATH . $path);
        self::assertIsString($source);
        return $source;
    }

    public function testPreparationNormalizesAndFreezesTheClassCohortPopulationKey(): void
    {
        $service = new PsychologyPreparationService();
        $method = new ReflectionMethod($service, 'populationKey');
        self::assertSame('KELAS_7.A', $method->invoke($service, '  Kelas 7.A  '));
        self::assertSame('ROMBEL_XI_2', $method->invoke($service, 'Rombel XI/2'));
        self::assertNull($method->invoke($service, '---'));
        self::assertNull($method->invoke($service, str_repeat('A', 65)));
    }

    public function testInstrumentDetailReturnsRevisionHistoryAndRevisionAuditIsRecorded(): void
    {
        $source = $this->source('Services/PsychologyInstrumentService.php');
        self::assertStringContainsString("'revision_history'", $source);
        self::assertStringContainsString("'current_revision_no'", $source);
        self::assertStringContainsString('REVISE_PSYCHOLOGY_ITEM', $source);
        self::assertStringContainsString('previous_revision_id', $source);
        self::assertStringContainsString('refreshDraftFingerprint', $source);
    }

    public function testPreflightRejectsUnsupportedReverseScoringAndDuplicateMatrixTuples(): void
    {
        $source = $this->source('Services/PsychologyInstrumentService.php');
        self::assertStringContainsString('reverse_scoring', $source);
        self::assertStringContainsString('seenMatrixTuples', $source);
        self::assertStringContainsString('Matriks item', $source);
        self::assertStringContainsString("'MOST', 'LEAST'", $source);
    }

    public function testPopulationNormAuthoringValidatesInterpretationAndStableGroupKey(): void
    {
        $source = $this->source('Services/PsychologyInstrumentService.php');
        self::assertStringContainsString('mb_strlen($interpretation) > 2000', $source);
        self::assertStringContainsString('isValidNormGroup($group)', $source);
        self::assertStringContainsString("'interpretation' => " . '$' . "interpretation", $source);
    }

    public function testVisualAuthoringAndMediaPreviewControlsArePresentAndWired(): void
    {
        $view = file_get_contents(ROOTPATH . 'app/Views/manager/psychology/instruments.php');
        $script = file_get_contents(ROOTPATH . 'assets/js/manager-psychology-instruments.js');
        self::assertIsString($view);
        self::assertIsString($script);
        foreach (['psychOptionEditor', 'psychScoreEditor', 'psychDimensionMapEditor',
            'psychQuestionMediaPreview', 'psychRevisionNote'] as $id) {
            self::assertStringContainsString($id, $view);
            self::assertStringContainsString($id, $script);
        }
    }

    public function testPopulationSnapshotMigrationAddsColumnAndLookupIndex(): void
    {
        $sql = file_get_contents(ROOTPATH . 'docs/CBT-HERO_PHASE_5H_PSYCHOLOGY_POPULATION_NORM_UPGRADE.sql');
        self::assertIsString($sql);
        self::assertStringContainsString('psych_population_key_snapshot VARCHAR(64) NULL', $sql);
        self::assertStringContainsString('idx_assignment_psych_population', $sql);
    }
    public function testInstrumentIdentityUpdateIsDraftOnlyAuditedAndInvalidatesFingerprints(): void
    {
        $service = $this->source('Services/PsychologyInstrumentService.php');
        $controller = $this->source('Controllers/Api/Manager/Psychology/PsychologyInstrumentController.php');
        $routes = file_get_contents(ROOTPATH . 'app/Config/Routes.php');
        self::assertIsString($routes);
        self::assertStringContainsString('public function updateIdentity(int $versionId', $service);
        self::assertStringContainsString("status <> 'DRAFT' OR locked_at IS NOT NULL", $service);
        self::assertStringContainsString("'fingerprint' => null", $service);
        self::assertStringContainsString('UPDATE_PSYCH_INSTRUMENT_IDENTITY', $service);
        self::assertStringContainsString('updateIdentity(', $controller);
        self::assertStringContainsString("psychology/versions/(:num)/identity", $routes);
        $view = file_get_contents(ROOTPATH . 'app/Views/manager/psychology/instruments.php');
        $script = file_get_contents(ROOTPATH . 'assets/js/manager-psychology-instruments.js');
        self::assertIsString($view);
        self::assertIsString($script);
        self::assertStringContainsString('psychIdentitySubmit', $view);
        self::assertStringContainsString("'/identity', 'PUT'", $script);
    }

    public function testSectionPlannedItemCountIsPersistedAndCappedAcrossVersion(): void
    {
        $service = $this->source('Services/PsychologyInstrumentService.php');
        $view = file_get_contents(ROOTPATH . 'app/Views/manager/psychology/instruments.php');
        $script = file_get_contents(ROOTPATH . 'assets/js/manager-psychology-instruments.js');
        self::assertIsString($view);
        self::assertIsString($script);
        self::assertStringContainsString("'planned_item_count' => \$plannedItemCount", $service);
        self::assertStringContainsString('Total rencana butir seluruh bagian tidak boleh melebihi 200.', $service);
        self::assertStringContainsString('Jumlah rencana tidak boleh lebih kecil dari butir yang sudah tersusun.', $service);
        self::assertStringContainsString('psychSectionPlannedCount', $view);
        self::assertStringContainsString('planned_item_count:', $script);
        self::assertStringContainsString('planned_item_count', $service);
    }

    public function testWordTemplateIsGeneratedFromSelectedDraftVersionStructure(): void
    {
        $service = $this->source('Services/PsychologyImportService.php');
        $controller = $this->source('Controllers/Api/Manager/Psychology/PsychologyImportController.php');
        $routes = file_get_contents(ROOTPATH . 'app/Config/Routes.php');
        $view = file_get_contents(ROOTPATH . 'app/Views/manager/psychology/instruments.php');
        $script = file_get_contents(ROOTPATH . 'assets/js/manager-psychology-instruments.js');
        self::assertIsString($routes);
        self::assertIsString($view);
        self::assertIsString($script);
        self::assertStringContainsString('public function templateForVersion(int $versionId)', $service);
        self::assertStringContainsString("where('v.id', \$versionId)", $service);
        self::assertStringContainsString('planned_item_count', $service);
        self::assertStringContainsString('AUTHORING_INCOMPLETE', $service);
        self::assertStringContainsString('w:orient="landscape"', $service);
        self::assertStringContainsString('Bagian ', $service);
        self::assertStringContainsString('templateForVersion((int) $versionId)', $controller);
        self::assertStringContainsString('psychology/versions/(:num)/template/docx', $routes);
        self::assertStringContainsString('psychDownloadTemplate', $view);
        self::assertStringContainsString('psychIdentityPanel', $view);
        self::assertStringContainsString('psychStructurePanel', $view);
        self::assertStringContainsString('psychItemsPanel', $view);
        self::assertStringContainsString('psychImportPanel', $view);
        self::assertStringContainsString('data-psych-step-panel="identity"', $view);
        self::assertStringContainsString('data-psych-step-target="import"', $view);
        self::assertStringContainsString('data-psych-step-identity-column', $view);
        self::assertStringContainsString('data-psych-step-instrument-column', $view);
        self::assertStringContainsString('Ikuti urutan kerja:', $view);
        self::assertStringContainsString('setAuthoringStep', $script);
        self::assertStringContainsString('Tambahkan minimal satu Bagian dan satu Dimensi', $script);
        self::assertStringContainsString("panel.classList.toggle('d-none'", $script);
        self::assertStringContainsString("instrumentColumn.classList.toggle('col-xl-12'", $script);
        self::assertStringContainsString('/template/docx', $script);
    }

    public function testAuthoringNavigationMatchesIdentityStructureItemsThenWordImportOrder(): void
    {
        $view = $this->source('Views/manager/psychology/instruments.php');
        $identity = strpos($view, 'id="psychIdentityPanel"');
        $structure = strpos($view, 'id="psychStructurePanel"');
        $items = strpos($view, 'id="psychItemsPanel"');
        $import = strpos($view, 'id="psychImportPanel"');
        self::assertNotFalse($identity);
        self::assertNotFalse($structure);
        self::assertNotFalse($items);
        self::assertNotFalse($import);
        self::assertTrue($identity < $structure);
        self::assertTrue($structure < $items);
        self::assertTrue($items < $import);
        $itemsStep = strpos($view, '<div class="row g-3" data-psych-step-panel="items">');
        self::assertNotFalse($itemsStep);
        $structurePanel = substr($view, $structure, $itemsStep - $structure);
        self::assertStringNotContainsString('data-psych-step-panel="items"', $structurePanel);
        self::assertStringContainsString('Lanjut ke Butir & Penskoran', $structurePanel);
        $itemsStage = substr($view, $itemsStep, $import - $itemsStep);
        self::assertStringContainsString('Lanjut ke Template Word & Impor', $itemsStage);
        self::assertStringContainsString('Lanjut ke Struktur', $view);
        self::assertStringContainsString('id="psychScoringPanel"', $view);
    }

    public function testNegativePointsAreAllowedOnlyForMostLeastLeastRole(): void
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'isValidScoringPoints');
        self::assertTrue($method->invoke($service, -1.0, 'MOST_LEAST', 'LEAST'));
        self::assertTrue($method->invoke($service, 0.0, 'MOST_LEAST', 'IGNORE'));
        self::assertFalse($method->invoke($service, -1.0, 'MOST_LEAST', 'MOST'));
        self::assertFalse($method->invoke($service, -1.0, 'MOST_LEAST', 'IGNORE'));
        self::assertTrue($method->invoke($service, -1.0, 'SINGLE_CHOICE', 'LEAST', 'MOST_LEAST'));
        self::assertFalse($method->invoke($service, -1.0, 'SINGLE_CHOICE', 'LEAST', 'LIKERT'));
        self::assertFalse($method->invoke($service, -1.0, 'LIKERT', 'SELECT'));
        self::assertFalse($method->invoke($service, INF, 'MOST_LEAST', 'LEAST'));

        $source = $this->source('Services/PsychologyInstrumentService.php');
        $answer = $this->source('Services/PsychologyAnswerService.php');
        $import = $this->source('Services/PsychologyImportService.php');
        self::assertStringContainsString('isValidScoringPoints($points, (string) $item[\'response_mode\'], $role, $itemType)', $source);
        self::assertStringContainsString("['MOST_LEAST', 'SINGLE_CHOICE']", $source);
        self::assertStringContainsString('($points < 0 && !($isMostLeast && $role === \'LEAST\'))', $answer);
        self::assertStringContainsString('($points < 0 && !($section[\'response_mode\'] === \'MOST_LEAST\' && $role === \'LEAST\'))', $import);
    }

    public function testMostLeastManualEditorShowsSeparateMostAndLeastPointInputs(): void
    {
        $script = $this->source('../assets/js/manager-psychology-instruments.js');
        self::assertStringContainsString("const requiredRoles = mostLeast ? ['MOST', 'LEAST'] : [];", $script);
        self::assertStringContainsString('Poin Sesuai (MOST)', $script);
        self::assertStringContainsString('Poin Tidak Sesuai (LEAST)', $script);
    }

}
