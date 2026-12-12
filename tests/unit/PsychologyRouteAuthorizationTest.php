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
}
