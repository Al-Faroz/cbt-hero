<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyRouteAuthorizationTest extends CIUnitTestCase
{
    public function testPsychologyManagerApiRoutesUseExamPermissionFilterBeforeRegistration(): void
    {
        $source = file_get_contents(APPPATH . 'Config/Routes.php');
        self::assertIsString($source);

        $filterDeclaration = strpos($source, "\$examFilter = ['filter' => 'manager-role:master.exam.manage,api'];");
        $psychologyRouteGroup = strpos($source, "\$psychology = ");
        self::assertNotFalse($filterDeclaration);
        self::assertNotFalse($psychologyRouteGroup);
        self::assertLessThan($psychologyRouteGroup, $filterDeclaration);
        self::assertStringContainsString("psychology/instruments', \$psychology . 'index', \$examFilter", $source);
        self::assertStringContainsString("psychology/jadwal/(:num)/results', 'Api", $source);
    }

    public function testPsychologyAttemptStartUsesThePsychologyPreparationResolver(): void
    {
        $source = file_get_contents(APPPATH . 'Services/AttemptStartService.php');
        self::assertIsString($source);
        self::assertStringContainsString('$psychologySchedule', $source);
        self::assertStringContainsString('new PsychologyPreparationService())->readyAssignmentForStart', $source);
    }

    public function testPsychologyAttemptBootstrapUsesThePsychologyRuntimeRenderer(): void
    {
        $source = file_get_contents(APPPATH . 'Services/AttemptBootstrapService.php');
        self::assertIsString($source);
        self::assertStringContainsString('new PsychologyRuntimeItemService())->items', $source);
    }
    public function testPsychologyA4GuidePosterIsLinkedAndProtectedByExamPermission(): void
    {
        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        $managerView = file_get_contents(APPPATH . 'Views/manager/psychology/instruments.php');
        $controller = file_get_contents(APPPATH . 'Controllers/Manager/Psychology/GuideController.php');
        $poster = file_get_contents(APPPATH . 'Views/manager/psychology/guide-poster.php');

        self::assertIsString($routes);
        self::assertIsString($managerView);
        self::assertIsString($controller);
        self::assertIsString($poster);

        $routePosition = strpos($routes, "master-ujian/psikologi/panduan', 'Manager\\\\Psychology\\\\GuideController::index'");
        self::assertNotFalse($routePosition);
        self::assertStringContainsString("manager-role:master.exam.manage", substr($routes, $routePosition, 220));
        self::assertStringContainsString("manager/master-ujian/psikologi/panduan", $managerView);
        self::assertStringContainsString("guide-poster", $controller);
        self::assertStringContainsString('Word (.docx) saja', $poster);
        self::assertStringContainsString('Gaya dan Kebiasaan Belajar', $poster);
        self::assertStringContainsString('Cetak / Simpan sebagai PDF', $poster);
        self::assertStringNotContainsString('Excel', $poster);
    }

    public function testPsychologyReportExportsUseSeparatePermissionBoundRoutes(): void
    {
        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        $controller = file_get_contents(APPPATH . 'Controllers/Api/Manager/Psychology/PsychologyResultController.php');
        $view = file_get_contents(APPPATH . 'Views/manager/psychology/results.php');
        self::assertIsString($routes);
        self::assertIsString($controller);
        self::assertIsString($view);

        self::assertStringContainsString("psychology/jadwal/(:num)/export.xlsx', 'Api\\\\Manager\\\\Psychology\\\\PsychologyResultController::exportXlsx", $routes);
        self::assertStringContainsString("psychology/jadwal/(:num)/print', 'Api\\\\Manager\\\\Psychology\\\\PsychologyResultController::printable", $routes);
        self::assertStringContainsString("psychology/results/(:num)/print', 'Api\\\\Manager\\\\Psychology\\\\PsychologyResultController::individualPdf", $routes);
        self::assertStringContainsString("['filter' => 'manager-role:psychology.results.export,api']", $routes);
        self::assertStringContainsString("['filter' => 'manager-role:psychology.responses.view,api']", $routes);
        self::assertStringContainsString('function exportXlsx', $controller);
        self::assertStringContainsString('function printable', $controller);
        self::assertStringContainsString('function individualPdf', $controller);
        self::assertStringContainsString('psychExportXlsx', $view);
        self::assertStringContainsString('psychPrintResults', $view);
    }


    public function testPsychologyResultServicesEnforceRolePermissionsOutsideTheRouteLayer(): void
    {
        $permissions = new \App\Services\PermissionService();
        self::assertTrue($permissions->hasPermission('ADMIN', \App\Services\PermissionService::PSYCHOLOGY_RESULTS_VIEW));
        self::assertTrue($permissions->hasPermission('OPERATOR', \App\Services\PermissionService::PSYCHOLOGY_RESULTS_VIEW));
        foreach ([
            \App\Services\PermissionService::PSYCHOLOGY_RESPONSES_VIEW,
            \App\Services\PermissionService::PSYCHOLOGY_SCORING,
            \App\Services\PermissionService::PSYCHOLOGY_EXPORT,
            \App\Services\PermissionService::PSYCHOLOGY_FINALIZE,
            \App\Services\PermissionService::PSYCHOLOGY_AUDIT_VIEW,
        ] as $permission) {
            self::assertTrue($permissions->hasPermission('ADMIN', $permission));
            self::assertFalse($permissions->hasPermission('OPERATOR', $permission));
        }

        $service = file_get_contents(APPPATH . 'Services/PsychologyResultService.php');
        self::assertIsString($service);
        foreach ([
            'PSYCHOLOGY_RESULTS_VIEW',
            'PSYCHOLOGY_RESPONSES_VIEW',
            'PSYCHOLOGY_SCORING',
            'PSYCHOLOGY_EXPORT',
            'PSYCHOLOGY_AUDIT_VIEW',
        ] as $permission) {
            self::assertStringContainsString($permission, $service);
        }
    }


    public function testRestrictedOperatorResultViewDoesNotExposeParticipantColumnLabel(): void
    {
        $view = file_get_contents(APPPATH . 'Views/manager/psychology/results.php');
        self::assertIsString($view);
        self::assertStringContainsString(
            '$canViewPsychologyResponses ? \'Peserta\' : \'Informasi\'',
            $view
        );
        self::assertStringContainsString("data-can-view-responses=", $view);
    }

    public function testPsychologyExcelImportIsClosedWithoutRemovingAcademicExcelTemplate(): void
    {
        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        self::assertIsString($routes);
        $psychologyStart = strpos($routes, '$psychology = ');
        $bankExcel = strpos($routes, "import-template/bank-soal.xlsx");
        self::assertNotFalse($psychologyStart);
        self::assertNotFalse($bankExcel);
        $psychologyRoutes = substr($routes, $psychologyStart, $bankExcel - $psychologyStart);
        self::assertStringNotContainsString("psychology/template/xlsx", $psychologyRoutes);
        self::assertStringNotContainsString("psychology/template/excel", $psychologyRoutes);
        self::assertStringContainsString("import-template/bank-soal.xlsx", $routes);
    }


    public function testPsychologyResultsNeverEnterParticipantOrPublicLiveScoringRoutes(): void
    {
        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        self::assertIsString($routes);
        $participantEnd = strpos($routes, 'MANAGER REALM');
        self::assertNotFalse($participantEnd);
        $participantRoutes = substr($routes, 0, $participantEnd);
        self::assertStringNotContainsString("psychology/jadwal/", $participantRoutes);
        self::assertStringNotContainsString("psychology/results/", $participantRoutes);

        $liveScoring = file_get_contents(APPPATH . 'Services/LiveScoringService.php');
        self::assertIsString($liveScoring);
        self::assertStringNotContainsString('psych_dimension_result', $liveScoring);
        self::assertStringNotContainsString('PSYCHOLOGY', $liveScoring);
    }

}
