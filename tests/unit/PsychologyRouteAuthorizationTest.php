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
        $psychologyRouteGroup = strpos($source, "\$psychology = 'Api\\Manager\\Psychology\\PsychologyInstrumentController::';");

        self::assertNotFalse($filterDeclaration);
        self::assertNotFalse($psychologyRouteGroup);
        self::assertLessThan($psychologyRouteGroup, $filterDeclaration);
        self::assertStringContainsString("'psychology/jadwal/(:num)/results', 'Api\\Manager\\Psychology\\PsychologyResultController::index/$1', \$examFilter", $source);
    }
}
