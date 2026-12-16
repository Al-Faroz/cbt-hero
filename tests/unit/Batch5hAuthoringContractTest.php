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
        self::assertStringContainsString('data-psych-step-panel="template"', $view);
        self::assertStringContainsString('data-psych-step-panel="import"', $view);
        self::assertStringContainsString('data-psych-step-panel="preflight"', $view);
        self::assertStringContainsString('psychScoringModelForm', $view);
        self::assertStringContainsString('Ikuti delapan tahap penyusunan.', $view);
        self::assertStringContainsString('setAuthoringStep', $script);
        self::assertStringContainsString('Tambahkan minimal satu Bagian terlebih dahulu.', $script);
        self::assertStringContainsString('Tambahkan minimal satu Dimensi Pengukuran terlebih dahulu.', $script);
        self::assertStringContainsString("panel.classList.toggle('d-none'", $script);
        self::assertStringContainsString("instrumentColumn.classList.toggle('col-xl-12'", $script);
        self::assertStringContainsString('/template/docx', $script);
    }

    public function testWordTemplateCarriesSectionInstructionsAndStablePlannedItemCodes(): void
    {
        $service = $this->source('Services/PsychologyImportService.php');
        self::assertStringContainsString('instructions_html, sort_order, metadata_json', $service);
        self::assertStringContainsString("'BAGIAN ' . (string) \$section['name']", $service);
        self::assertStringContainsString('$instructionLine', $service);
        self::assertStringContainsString("strip_tags((string) (\$section['instructions_html'] ?? ''))", $service);
        self::assertStringContainsString("'ITM-' . strtoupper(substr(hash('sha256', (string) \$section['section_key']), 0, 12))", $service);
        self::assertStringContainsString("sprintf('%03d', \$slot + 1)", $service);
        self::assertStringContainsString("\$planned . ' butir.'", $service);
    }

    public function testAuthoringNavigationMatchesAllEightNormativeStagesInOrder(): void
    {
        $view = $this->source('Views/manager/psychology/instruments.php');
        $script = $this->source('../assets/js/manager-psychology-instruments.js');
        $steps = ['identity', 'sections', 'dimensions', 'scoring', 'summary', 'template', 'import', 'preflight'];
        $previousTarget = -1;
        foreach ($steps as $step) {
            $target = strpos($view, 'data-psych-step-target="' . $step . '"');
            self::assertNotFalse($target, 'Missing navigation target: ' . $step);
            self::assertGreaterThan($previousTarget, $target, 'Wizard navigation order is incorrect at: ' . $step);
            $previousTarget = $target;
            self::assertStringContainsString('data-psych-step-panel="' . $step . '"', $view);
            self::assertStringContainsString("'" . $step . "'", $script);
        }
        self::assertStringNotContainsString('data-psych-step-panel="items"', $view);
        $panelOrder = [
            strpos($view, 'data-psych-step-panel="sections"'),
            strpos($view, 'data-psych-step-panel="dimensions"'),
            strpos($view, 'data-psych-step-panel="scoring"'),
            strpos($view, 'data-psych-step-panel="summary"'),
            strpos($view, 'data-psych-step-panel="template"'),
            strpos($view, 'id="psychItemsPanel"'),
            strpos($view, 'id="psychImportPanel"'),
            strpos($view, 'data-psych-step-panel="preflight"'),
        ];
        foreach ($panelOrder as $position) self::assertNotFalse($position);
        $sortedPanelOrder = $panelOrder;
        sort($sortedPanelOrder);
        self::assertSame($sortedPanelOrder, $panelOrder, 'Wizard content panels must follow the eight normative stages.');
        self::assertStringContainsString('id="psychItemsPanel"', $view);
        self::assertStringContainsString('id="psychImportPanel"', $view);
        self::assertStringContainsString('id="psychScoringPanel"', $view);
        self::assertStringContainsString('id="psychPreflight"', $view);
        self::assertStringContainsString('id="psychPublish"', $view);
    }

    public function testScoringModelIsConfiguredBeforeItemsAndManualModeDoesNotSendMatrix(): void
    {
        $service = $this->source('Services/PsychologyInstrumentService.php');
        $import = $this->source('Services/PsychologyImportService.php');
        $script = $this->source('../assets/js/manager-psychology-instruments.js');
        $view = $this->source('Views/manager/psychology/instruments.php');
        self::assertStringContainsString("$" . "requestedModel", $service);
        self::assertStringContainsString('isScoringModelConfirmed', $service);
        self::assertStringContainsString('SCORING_MODEL_NOT_CONFIRMED', $service);
        self::assertStringContainsString('model_confirmed', $import);
        self::assertStringContainsString('SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE', $import);
        self::assertStringContainsString('IMPORT_STAGING_EXISTS', $import);
        self::assertStringContainsString('scoringModelConfirmed', $script);
        self::assertStringContainsString('SCORING_MODEL_LOCKED', $service);
        self::assertStringContainsString('assignedItems', $service);
        self::assertStringContainsString('activeImportJobs', $service);
        self::assertStringContainsString('$hasNormalization', $service);
        self::assertStringContainsString('hasStagedImports', $script);
        self::assertStringContainsString('finally { toggleEditor(); }', $script);
        self::assertStringContainsString("state.version?.scoring_model === 'MANUAL'", $script);
        self::assertStringContainsString('Model MANUAL tidak menggunakan matriks', $script);
        self::assertStringContainsString('psychScoringModelForm', $view);
        self::assertStringContainsString("scoring_model: 'MATRIX'", $script);
        self::assertStringContainsString('scoring_model: model', $script);
        self::assertStringContainsString('Tujuan/Kegunaan: ', $script);
        self::assertStringContainsString('Dimensi Pengukuran: ', $script);
        self::assertStringContainsString('slot butir belum diisi', $script);
        self::assertStringContainsString('psychReverseScoringField', $view);
        self::assertStringContainsString("points:''", $script);
        self::assertStringContainsString("score?.points ?? ''", $script);
        self::assertStringContainsString('tidak ada nilai psikometri yang diisi otomatis', $view);
        self::assertStringContainsString('pendingImportJobs', $service);
        self::assertStringContainsString('staging yang belum di-commit', $service);
        self::assertStringContainsString('state.preflightPassed', $script);
        self::assertStringContainsString('Jalankan Preflight dan selesaikan seluruh temuan wajib', $script);
    }

    public function testInstrumentPurposeIsRequiredByIdentityContract(): void
    {
        $service = $this->source('Services/PsychologyInstrumentService.php');
        $view = $this->source('Views/manager/psychology/instruments.php');
        self::assertStringContainsString("$" . "notes === ''", $service);
        self::assertStringContainsString('id="psychNotes"', $view);
        self::assertStringContainsString('id="psychNotesHelp"', $view);
        self::assertStringContainsString('psychNotes">Tujuan/Kegunaan Instrumen', $view);
        self::assertStringContainsString('aria-describedby="psychNotesHelp" required', $view);
    }

    public function testInstrumentCategoryMustBeExplicitAndLegacyNullIsNotDefaulted(): void
    {
        $view = $this->source('Views/manager/psychology/instruments.php');
        $script = $this->source('../assets/js/manager-psychology-instruments.js');
        self::assertStringContainsString('<option value="">Pilih kategori instrumen...</option>', $view);
        self::assertStringContainsString("$('psychCategory').value = state.instrument.category || '';", $script);
        self::assertStringContainsString("$('psychCategory').value = '';", $script);
        self::assertStringNotContainsString("$('psychCategory').value = 'PERSONALITY';", $script);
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

    public function testMostLeastManualEditorUsesOneExplicitRolePerTuple(): void
    {
        $script = $this->source('../assets/js/manager-psychology-instruments.js');
        self::assertStringNotContainsString("const requiredRoles = mostLeast ? ['MOST', 'LEAST'] : [];", $script);
        self::assertStringContainsString("['MOST','Sesuai (MOST)'],['LEAST','Tidak Sesuai (LEAST)'],['IGNORE','Abaikan (IGNORE)']", $script);
        self::assertStringContainsString("mostLeast ? '' : 'SELECT'", $script);
    }

}
