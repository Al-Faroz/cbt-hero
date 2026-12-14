<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

/*
|--------------------------------------------------------------------------
| PARTICIPANT REALM
|--------------------------------------------------------------------------
*/
$routes->get('/', 'Participant\\ParticipantAuthController::index');

$routes->get('live/(:segment)', 'Live\\LiveScoringController::index/$1');
$routes->get('api/live/(:segment)', 'Live\\LiveScoringController::snapshot/$1');

$routes->group(
    '',
    ['filter' => 'participant-auth'],
    static function (RouteCollection $routes): void {
        $routes->get(
            'ujian',
            'Participant\\ParticipantExamController::index'
        );

        $routes->get(
            'ujian/(:num)/konfirmasi',
            'Participant\\ParticipantExamController::confirmation/$1'
        );

        $routes->get('attempt/(:num)', 'Participant\\WorkspaceController::index/$1');
        $routes->get('attempt/(:num)/selesai', 'Participant\\FinishController::index/$1');
    }
);

/*
|--------------------------------------------------------------------------
| PARTICIPANT AUTH API
|--------------------------------------------------------------------------
*/
$routes->group('api/auth', static function (RouteCollection $routes): void {
    $routes->post(
        'login',
        'Participant\\ParticipantAuthController::login'
    );

    $routes->post(
        'logout',
        'Participant\\ParticipantAuthController::logout',
        ['filter' => 'participant-auth:api']
    );

    $routes->get(
        'session',
        'Participant\\ParticipantAuthController::sessionInfo',
        ['filter' => 'participant-auth:api']
    );
});

/*
|--------------------------------------------------------------------------
| PARTICIPANT EXAM DISCOVERY API
|--------------------------------------------------------------------------
*/
$routes->group(
    'api/ujian',
    ['filter' => 'participant-auth:api'],
    static function (RouteCollection $routes): void {
        $routes->get(
            '',
            'Api\\Participant\\ExamDiscoveryController::index'
        );

        $routes->get(
            '(:num)/konfirmasi',
            'Api\\Participant\\ExamDiscoveryController::confirmation/$1'
        );
        $routes->get(
            '(:num)/eligibility',
            'Api\\Participant\\ExamDiscoveryController::confirmation/$1'
        );
        $routes->post(
            '(:num)/start',
            'Api\\Participant\\AttemptController::start/$1'
        );
    }
);

/*
|--------------------------------------------------------------------------
| PARTICIPANT ATTEMPT API
|--------------------------------------------------------------------------
*/
$routes->group(
    'api/attempt',
    ['filter' => 'participant-auth:api'],
    static function (RouteCollection $routes): void {
        $routes->post('(:num)/resume', 'Api\\Participant\\AttemptController::resume/$1');
        $routes->post('(:num)/fullscreen-pause', 'Api\\Participant\\AttemptController::fullscreenPause/$1');
        $routes->post('(:num)/fullscreen-resume', 'Api\\Participant\\AttemptController::fullscreenResume/$1');
        $routes->get('(:num)/status', 'Api\\Participant\\AttemptController::status/$1');
        $routes->get('(:num)/revisions', 'Api\\Participant\\AttemptController::revisions/$1');
        $routes->get('(:num)/bootstrap', 'Api\\Participant\\BootstrapController::show/$1');
        $routes->get('(:num)/media/(:num)', 'Api\\Participant\\BootstrapController::media/$1/$2');
        $routes->post('(:num)/sync', 'Api\\Participant\\AnswerSyncController::sync/$1');
        $routes->post('(:num)/event', 'Api\\Participant\\ClientEventController::record/$1');
        $routes->post('(:num)/finalize', 'Api\\Participant\\FinalizeController::finalize/$1');
    }
);

/*
|--------------------------------------------------------------------------
| MANAGER REALM
|--------------------------------------------------------------------------
*/
$routes->get('manager', 'Manager\\ManagerAuthController::index');

/*
|--------------------------------------------------------------------------
| MANAGER AUTH API
|--------------------------------------------------------------------------
*/
$routes->group('manager/api/auth', static function (RouteCollection $routes): void {
    $routes->post('login', 'Manager\\ManagerAuthController::login');

    $routes->post(
        'logout',
        'Manager\\ManagerAuthController::logout',
        ['filter' => 'manager-auth:api']
    );

    $routes->get(
        'session',
        'Manager\\ManagerAuthController::sessionInfo',
        ['filter' => 'manager-auth:api']
    );
});

/*
|--------------------------------------------------------------------------
| MANAGER PROTECTED UI
|--------------------------------------------------------------------------
*/
$routes->group(
    'manager',
    ['filter' => 'manager-auth'],
    static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'Manager\\DashboardController::index');

        $routes->get(
            'master-data/rombel',
            'Manager\\Master\\RombelController::index',
            ['filter' => 'manager-role:master.data.manage']
        );

        $routes->get(
            'master-data/peserta',
            'Manager\\Master\\PesertaController::index',
            ['filter' => 'manager-role:master.data.manage']
        );
        $routes->get('master-data/peserta/import', 'Manager\\Master\\PesertaController::import',
            ['filter' => 'manager-role:master.data.manage']);
        $routes->get('master-data/mapel', 'Manager\\Master\\MataPelajaranController::index',
            ['filter' => 'manager-role:master.data.manage']);
        $routes->get('master-ujian/kegiatan', 'Manager\\Exam\\KegiatanController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/kegiatan/(:num)/peserta', 'Manager\\Exam\\PesertaUjianController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/kegiatan/(:num)/kartu', 'Manager\\Exam\\KartuUjianController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/kegiatan/(:num)/preflight', 'Manager\\Exam\\KegiatanPreflightController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/ruang', 'Manager\\Exam\\RuangController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal', 'Manager\\Bank\\BankSoalController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/psikologi', 'Manager\\Psychology\\InstrumentController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/psikologi/panduan', 'Manager\\Psychology\\GuideController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/jadwal', 'Manager\\Schedule\\JadwalController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/jadwal/(:num)/susulan', 'Manager\\Schedule\\SusulanController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/token', 'Manager\\Execution\\TokenController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/monitoring', 'Manager\\Execution\\MonitoringController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/live-scoring', 'Manager\\Execution\\LiveScoringController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/penilaian', 'Manager\\Scoring\\ScoringController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/koreksi', 'Manager\\Scoring\\CorrectionController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('pelaksanaan/finalisasi-hasil', 'Manager\\Scoring\\FinalizationController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('hasil/ujian', 'Manager\\Report\\HasilUjianController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('hasil/rekap', 'Manager\\Report\\RekapNilaiController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('hasil/analisis', 'Manager\\Report\\AnalisisSoalController::index',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('hasil/psikologi', 'Manager\\Psychology\\ResultController::index',
            ['filter' => 'manager-role:psychology.results.view']);
        $routes->get('hasil/export/(:segment)/xlsx', 'Manager\\Report\\ReportExportController::xlsx/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('hasil/export/(:segment)/pdf', 'Manager\\Report\\ReportExportController::pdf/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/soal/(:num)/live-edit', 'Manager\\Scoring\\LiveEditController::question/$1/$2',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/komposisi', 'Manager\\Bank\\BankTypeConfigController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/soal', 'Manager\\Bank\\SoalController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/soal-lanjutan', 'Manager\\Bank\\SoalController::advanced/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/impor', 'Manager\\Bank\\ImportSoalController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/cetak', 'Manager\\Bank\\PrintController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('master-ujian/bank-soal/(:num)/preview', 'Manager\\Bank\\PrintController::index/$1',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('import-template/bank-soal.xlsx', 'Api\\Manager\\Bank\\ImportSoalController::template/xlsx',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('import-template/bank-soal.docx', 'Api\\Manager\\Bank\\ImportSoalController::template/docx',
            ['filter' => 'manager-role:master.exam.manage']);
        $routes->get('import-template/peserta.xlsx', 'Api\\Manager\\Master\\PesertaImportController::template',
            ['filter' => 'manager-role:master.data.manage']);

        $routes->get(
            'system/users',
            'Manager\\System\\ManagerUserController::index',
            ['filter' => 'manager-role:system.users.manage']
        );
        $routes->get('system/settings', 'Manager\\System\\SettingsController::index',
            ['filter' => 'manager-role:system.settings.manage']);
        $routes->get('system/card-logo', 'Manager\\System\\CardLogoController::show');
    }
);

/*
|--------------------------------------------------------------------------
| MANAGER PROTECTED API
|--------------------------------------------------------------------------
*/
$routes->group(
    'manager/api',
    ['filter' => 'manager-auth:api'],
    static function (RouteCollection $routes): void {
        $rombel = 'Api\\Manager\\Master\\RombelController::';
        $filter = ['filter' => 'manager-role:master.data.manage,api'];
        $routes->get('rombel', $rombel . 'index', $filter);
        $routes->post('rombel', $rombel . 'create', $filter);
        $routes->get('rombel/(:num)', $rombel . 'show/$1', $filter);
        $routes->put('rombel/(:num)', $rombel . 'update/$1', $filter);
        $routes->patch('rombel/(:num)/status', $rombel . 'status/$1', $filter);
        $routes->delete('rombel/(:num)', $rombel . 'remove/$1', $filter);

        $peserta = 'Api\\Manager\\Master\\PesertaController::';
        $routes->get('peserta', $peserta . 'index', $filter);
        $routes->post('peserta', $peserta . 'create', $filter);
        $routes->get('peserta/rombel-options', $peserta . 'rombelOptions', $filter);
        $routes->get('peserta/(:num)', $peserta . 'show/$1', $filter);
        $routes->put('peserta/(:num)', $peserta . 'update/$1', $filter);
        $routes->patch('peserta/(:num)/status', $peserta . 'status/$1', $filter);
        $account = 'Api\\Manager\\Master\\ParticipantAccountController::';
        $routes->get('peserta/(:num)/account', $account . 'show/$1', $filter);
        $routes->get('peserta/(:num)/account/printable', $account . 'printable/$1', $filter);
        $routes->post('peserta/(:num)/account/generate-username', $account . 'generateUsername/$1', $filter);
        $routes->put('peserta/(:num)/account/username', $account . 'setUsername/$1', $filter);
        $routes->post('peserta/(:num)/account/reset-password', $account . 'resetPassword/$1', $filter);
        $routes->post('peserta/accounts/generate-usernames', $account . 'bulkUsername', $filter);
        $routes->post('peserta/accounts/regenerate-usernames', $account . 'bulkRegenerateUsername', $filter);
        $routes->post('peserta/accounts/reset-passwords', $account . 'bulkResetPassword', $filter);
        $import = 'Api\\Manager\\ImportController::';
        $routes->post('imports', $import . 'upload');
        $routes->get('imports/(:num)', $import . 'show/$1');
        $routes->get('imports/(:num)/items', $import . 'items/$1');
        $routes->post('imports/(:num)/parse', $import . 'parse/$1');
        $routes->post('imports/(:num)/validate', $import . 'validateJob/$1');
        $routes->patch('imports/(:num)/items/(:num)', $import . 'fix/$1/$2');
        $routes->post('imports/(:num)/items/(:num)/exclude', $import . 'exclude/$1/$2');
        $routes->post('imports/(:num)/items/(:num)/include', $import . 'includeItem/$1/$2');
        $routes->post('imports/(:num)/commit', $import . 'commit/$1');

        $mapel = 'Api\\Manager\\Master\\MataPelajaranController::';
        $routes->get('mapel', $mapel . 'index', $filter);
        $routes->post('mapel', $mapel . 'create', $filter);
        $routes->get('mapel/(:num)', $mapel . 'show/$1', $filter);
        $routes->put('mapel/(:num)', $mapel . 'update/$1', $filter);
        $routes->patch('mapel/(:num)/status', $mapel . 'status/$1', $filter);
        $routes->delete('mapel/(:num)', $mapel . 'remove/$1', $filter);

        $examFilter = ['filter' => 'manager-role:master.exam.manage,api'];
        $psychology = 'Api\\Manager\\Psychology\\PsychologyInstrumentController::';
        $routes->get('psychology/instruments', $psychology . 'index', $examFilter);
        $routes->post('psychology/kegiatan/(:num)/instruments', $psychology . 'create/$1', $examFilter);
        $routes->get('psychology/versions/(:num)', $psychology . 'detail/$1', $examFilter);
        $routes->put('psychology/versions/(:num)/identity', $psychology . 'updateIdentity/$1', $examFilter);
        $routes->post('psychology/instruments/(:num)/versions', $psychology . 'createVersion/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/sections', $psychology . 'saveSection/$1', $examFilter);
        $routes->put('psychology/versions/(:num)/sections/(:num)', $psychology . 'updateSection/$1/$2', $examFilter);
        $routes->post('psychology/versions/(:num)/items', $psychology . 'assignItem/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/items/create', $psychology . 'createItem/$1', $examFilter);
        $routes->put('psychology/versions/(:num)/items/revise', $psychology . 'reviseItem/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/dimensions', $psychology . 'createDimension/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/norms', $psychology . 'saveNorm/$1', $examFilter);
        $routes->put('psychology/versions/(:num)/scoring-config', $psychology . 'saveScoringConfig/$1', $examFilter);
        $routes->get('psychology/versions/(:num)/preflight', $psychology . 'preflight/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/publish', $psychology . 'publish/$1', $examFilter);
        $psychImport = 'Api\\Manager\\Psychology\\PsychologyImportController::';
        $routes->get('psychology/import-template/(:segment)', $psychImport . 'template/$1', $examFilter);
        $routes->get('psychology/versions/(:num)/template/docx', $psychImport . 'templateForVersion/$1', $examFilter);
        $routes->get('psychology/versions/(:num)/imports', $psychImport . 'index/$1', $examFilter);
        $routes->post('psychology/versions/(:num)/imports', $psychImport . 'upload/$1', $examFilter);
        $routes->get('psychology/versions/(:num)/imports/(:num)', $psychImport . 'show/$1/$2', $examFilter);
        $routes->post('psychology/versions/(:num)/imports/(:num)/validate', $psychImport . 'validateJob/$1/$2', $examFilter);
        $routes->post('psychology/versions/(:num)/imports/(:num)/items/(:num)/exclude', $psychImport . 'exclude/$1/$2/$3', $examFilter);
        $routes->post('psychology/versions/(:num)/imports/(:num)/items/(:num)/include', $psychImport . 'includeItem/$1/$2/$3', $examFilter);
        $routes->post('psychology/versions/(:num)/imports/(:num)/commit', $psychImport . 'commit/$1/$2', $examFilter);
        $psychResultsFilter = ['filter' => 'manager-role:psychology.results.view,api'];
        $psychResponsesFilter = ['filter' => 'manager-role:psychology.responses.view,api'];
        $psychScoringFilter = ['filter' => 'manager-role:psychology.scoring.manage,api'];
        $psychExportFilter = ['filter' => 'manager-role:psychology.results.export,api'];
        $psychAuditFilter = ['filter' => 'manager-role:psychology.audit.view,api'];
        $routes->get('psychology/jadwal/(:num)/results', 'Api\\Manager\\Psychology\\PsychologyResultController::index/$1', $psychResultsFilter);
        $routes->get('psychology/jadwal/(:num)/pending-scoring', 'Api\\Manager\\Psychology\\PsychologyResultController::pendingScoring/$1', $psychScoringFilter);
        $routes->get('psychology/jadwal/(:num)/export', 'Api\\Manager\\Psychology\\PsychologyResultController::export/$1', $psychExportFilter);
        $routes->get('psychology/jadwal/(:num)/export.xlsx', 'Api\\Manager\\Psychology\\PsychologyResultController::exportXlsx/$1', $psychExportFilter);
        $routes->get('psychology/jadwal/(:num)/print', 'Api\\Manager\\Psychology\\PsychologyResultController::printable/$1', $psychExportFilter);
        $routes->get('psychology/results/(:num)', 'Api\\Manager\\Psychology\\PsychologyResultController::detail/$1', $psychResponsesFilter);
        $routes->get('psychology/results/(:num)/print', 'Api\\Manager\\Psychology\\PsychologyResultController::individualPdf/$1', $psychResponsesFilter);
        $routes->get('psychology/jadwal/(:num)/audit-history', 'Api\\Manager\\Psychology\\PsychologyResultController::auditHistory/$1', $psychAuditFilter);
        $routes->post('psychology/responses/(:num)/manual-score', 'Api\\Manager\\Scoring\\CorrectionController::manualScore/$1', $psychScoringFilter);

        $kegiatan = 'Api\\Manager\\Exam\\KegiatanController::';
        $routes->get('kegiatan', $kegiatan . 'index', $examFilter);
        $routes->post('kegiatan', $kegiatan . 'create', $examFilter);
        $routes->get('kegiatan/defaults', $kegiatan . 'defaults', $examFilter);
        $routes->get('kegiatan/(:num)', $kegiatan . 'show/$1', $examFilter);
        $routes->put('kegiatan/(:num)', $kegiatan . 'update/$1', $examFilter);
        $routes->delete('kegiatan/(:num)', $kegiatan . 'remove/$1', $examFilter);
        $pesertaUjian = 'Api\\Manager\\Exam\\PesertaUjianController::';
        $routes->get('kegiatan/(:num)/peserta', $pesertaUjian . 'index/$1', $examFilter);
        $routes->get('kegiatan/(:num)/peserta/candidates', $pesertaUjian . 'candidates/$1', $examFilter);
        $routes->post('kegiatan/(:num)/peserta', $pesertaUjian . 'assign/$1', $examFilter);
        $routes->post('kegiatan/(:num)/peserta/bulk-remove', $pesertaUjian . 'bulkRemove/$1', $examFilter);
        $routes->delete('kegiatan/(:num)/peserta/(:num)', $pesertaUjian . 'remove/$1/$2', $examFilter);
        $ruang = 'Api\\Manager\\Exam\\RuangController::';
        $routes->get('ruang', $ruang . 'index', $examFilter);
        $routes->get('ruang/options', $ruang . 'options', $examFilter);
        $routes->post('ruang', $ruang . 'create', $examFilter);
        $routes->put('ruang/(:num)', $ruang . 'update/$1', $examFilter);
        $routes->patch('ruang/(:num)/status', $ruang . 'status/$1', $examFilter);
        $routes->delete('ruang/(:num)', $ruang . 'remove/$1', $examFilter);
        $routes->post('kegiatan/(:num)/peserta/assign-ruang', $ruang . 'assign/$1', $examFilter);
        $routes->patch('kegiatan/(:num)/peserta/(:num)/ruang', $ruang . 'assignIndividual/$1/$2', $examFilter);
        $routes->post('kegiatan/(:num)/nomor-peserta/generate',
            'Api\\Manager\\Exam\\NomorPesertaController::generate/$1', $examFilter);
        $bank = 'Api\\Manager\\Bank\\BankSoalController::';
        $routes->get('bank-soal', $bank . 'index', $examFilter);
        $routes->get('bank-soal/options', $bank . 'options', $examFilter);
        $routes->post('bank-soal', $bank . 'create', $examFilter);
        $routes->get('bank-soal/(:num)', $bank . 'show/$1', $examFilter);
        $routes->put('bank-soal/(:num)', $bank . 'update/$1', $examFilter);
        $routes->delete('bank-soal/(:num)', $bank . 'remove/$1', $examFilter);
        $routes->get('bank-soal/(:num)/preflight', $bank . 'preflight/$1', $examFilter);
        $routes->post('bank-soal/(:num)/ready', $bank . 'ready/$1', $examFilter);
        $routes->post('bank-soal/(:num)/draft', $bank . 'draft/$1', $examFilter);
        $routes->get('bank-soal/(:num)/type-config', 'Api\\Manager\\Bank\\BankTypeConfigController::index/$1', $examFilter);
        $routes->put('bank-soal/(:num)/type-config', 'Api\\Manager\\Bank\\BankTypeConfigController::update/$1', $examFilter);
        $question = 'Api\\Manager\\Bank\\SoalController::';
        $routes->get('bank-soal/(:num)/soal', $question . 'index/$1', $examFilter);
        $routes->post('bank-soal/(:num)/soal', $question . 'create/$1', $examFilter);
        $routes->get('bank-soal/(:num)/soal/(:num)', $question . 'show/$1/$2', $examFilter);
        $routes->put('bank-soal/(:num)/soal/(:num)', $question . 'update/$1/$2', $examFilter);
        $routes->post('bank-soal/(:num)/soal/bulk-delete', $question . 'bulkDelete/$1', $examFilter);
        $routes->delete('bank-soal/(:num)/soal/(:num)', $question . 'remove/$1/$2', $examFilter);
        $import = 'Api\\Manager\\Bank\\ImportSoalController::';
        $routes->get('bank-soal/template/(:segment)', $import . 'template/$1', $examFilter);
        $routes->get('bank-soal/(:num)/template/(:segment)', $import . 'bankTemplate/$1/$2', $examFilter);
        $routes->get('bank-soal/(:num)/imports', $import . 'index/$1', $examFilter);
        $routes->post('bank-soal/(:num)/imports', $import . 'upload/$1', $examFilter);
        $routes->get('bank-soal/(:num)/imports/(:num)', $import . 'show/$1/$2', $examFilter);
        $routes->post('bank-soal/(:num)/imports/(:num)/validate', $import . 'validateJob/$1/$2', $examFilter);
        $routes->put('bank-soal/(:num)/imports/(:num)/items/(:num)/(:segment)', $import . 'change/$1/$2/$3/$4', $examFilter);
        $routes->post('bank-soal/(:num)/imports/(:num)/commit', $import . 'commit/$1/$2', $examFilter);
        $routes->post('question-media', 'Api\\Manager\\Bank\\MediaController::upload', $examFilter);
        $routes->get('question-media/(:num)', 'Api\\Manager\\Bank\\MediaController::show/$1', $examFilter);

        $routes->get('results/options', 'Api\\Manager\\Report\\HasilUjianController::options', $examFilter);
        $routes->get('results', 'Api\\Manager\\Report\\HasilUjianController::index', $examFilter);
        $routes->get('results/(:num)', 'Api\\Manager\\Report\\HasilUjianController::show/$1', $examFilter);
        $routes->get('reports/rekap/options', 'Api\\Manager\\Report\\RekapNilaiController::options', $examFilter);
        $routes->get('reports/rekap', 'Api\\Manager\\Report\\RekapNilaiController::index', $examFilter);
        $routes->get('reports/analysis/options', 'Api\\Manager\\Report\\AnalisisSoalController::options', $examFilter);
        $routes->get('reports/analysis', 'Api\\Manager\\Report\\AnalisisSoalController::index', $examFilter);
        $routes->get('reports/analysis/(:num)', 'Api\\Manager\\Report\\AnalisisSoalController::show/$1', $examFilter);

        $jadwal = 'Api\\Manager\\Schedule\\JadwalController::';
        $routes->get('jadwal', $jadwal . 'index', $examFilter);
        $routes->get('jadwal/options', $jadwal . 'options', $examFilter);
        $routes->post('jadwal', $jadwal . 'create', $examFilter);
        $routes->get('jadwal/(:num)', $jadwal . 'show/$1', $examFilter);
        $routes->put('jadwal/(:num)', $jadwal . 'update/$1', $examFilter);
        $routes->patch('jadwal/(:num)/access', $jadwal . 'access/$1', $examFilter);
        $routes->post('jadwal/(:num)/extend-start-window', $jadwal . 'extendStartWindow/$1', $examFilter);
        $routes->patch('jadwal/(:num)/result-visibility', $jadwal . 'resultVisibility/$1', $examFilter);
        $routes->post('jadwal/(:num)/add-time', $jadwal . 'addTime/$1', $examFilter);
        $routes->delete('jadwal/(:num)', $jadwal . 'remove/$1', $examFilter);

        $susulan = 'Api\\Manager\\Schedule\\SusulanController::';
        $routes->get('jadwal/(:num)/susulan', $susulan . 'index/$1', $examFilter);
        $routes->get('jadwal/(:num)/susulan/candidates', $susulan . 'candidates/$1', $examFilter);
        $routes->post('jadwal/(:num)/susulan', $susulan . 'create/$1', $examFilter);
        $routes->post('jadwal/(:num)/targets/(:num)/cancel', $susulan . 'cancelTarget/$1/$2', $examFilter);

        $preparation = 'Api\\Manager\\Schedule\\PreparationController::';
        $routes->get('jadwal/(:num)/preparation', $preparation . 'status/$1', $examFilter);
        $routes->post('jadwal/(:num)/prepare', $preparation . 'prepare/$1', $examFilter);
        $routes->post('jadwal/(:num)/prepare/rebuild', $preparation . 'rebuild/$1', $examFilter);
        $routes->get('jadwal/(:num)/prepared-assignments', $preparation . 'assignments/$1', $examFilter);
        $routes->get('prepared-assignments/(:num)', $preparation . 'detail/$1', $examFilter);

        $token = 'Api\\Manager\\Execution\\TokenController::';
        $routes->get('token', $token . 'index', $examFilter);
        $routes->patch('token/state', $token . 'state', $examFilter);
        $routes->post('token/rotate', $token . 'rotate', $examFilter);
        $routes->post('token/generate', $token . 'generate', $examFilter);
        $routes->patch('token/auto-rotate', $token . 'autoRotate', $examFilter);

        $liveScoring = 'Api\\Manager\\Execution\\LiveScoringController::';
        $routes->get('live-scoring', $liveScoring . 'state', $examFilter);
        $routes->get('live-scoring/options', $liveScoring . 'options', $examFilter);
        $routes->post('live-scoring/start', $liveScoring . 'start', $examFilter);
        $routes->post('live-scoring/stop', $liveScoring . 'stop', $examFilter);
        $routes->post('live-scoring/regenerate', $liveScoring . 'regenerate', $examFilter);

        $monitoring = 'Api\\Manager\\Execution\\MonitoringController::';
        $routes->get('monitoring/options', $monitoring . 'options', $examFilter);
        $routes->get('monitoring/summary', $monitoring . 'summary', $examFilter);
        $routes->get('monitoring/attempts', $monitoring . 'attempts', $examFilter);
        $routes->get('monitoring/attempts/(:num)', $monitoring . 'detail/$1', $examFilter);

        $attemptControl = 'Api\\Manager\\Execution\\AttemptControlController::';
        $routes->post('monitoring/attempts/(:num)/reset-access', $attemptControl . 'resetAccess/$1', $examFilter);
        $routes->post('monitoring/reset-access', $attemptControl . 'resetAccess', $examFilter);
        $routes->post('monitoring/attempts/(:num)/add-time', $attemptControl . 'addTime/$1', $examFilter);
        $routes->post('monitoring/add-time', $attemptControl . 'addTime', $examFilter);
        $routes->post('monitoring/attempts/(:num)/force-finish', $attemptControl . 'forceFinish/$1', $examFilter);
        $routes->post('monitoring/force-finish', $attemptControl . 'forceFinish', $examFilter);

        $scoring = 'Api\\Manager\\Scoring\\ScoringController::';
        $routes->get('results/attempts/(:num)', $scoring . 'attempt/$1', $examFilter);
        $routes->get('scoring/questions', $scoring . 'questions', $examFilter);
        $routes->get('scoring/questions/(:num)/responses', $scoring . 'responses/$1', $examFilter);
        $routes->get('scoring/responses/(:num)/history', $scoring . 'adjustmentHistory/$1', $examFilter);
        $routes->get('scoring/responses/(:num)/history', $scoring . 'adjustmentHistory/$1', $examFilter);

        $correction = 'Api\\Manager\\Scoring\\CorrectionController::';
        $routes->post('scoring/responses/(:num)/manual-score', $correction . 'manualScore/$1', $examFilter);
        $routes->post('scoring/jadwal/(:num)/rescore', $correction . 'rescore/$1', $examFilter);

        $finalization = 'Api\\Manager\\Scoring\\FinalizationController::';
        $routes->post('results/jadwal/(:num)/finalize', $finalization . 'finalize/$1', $examFilter);

        $liveEdit = 'Api\\Manager\\Scoring\\LiveEditController::';
        $routes->get('bank-soal/(:num)/soal/(:num)/revisions', $liveEdit . 'revisions/$1/$2', $examFilter);
        $routes->post('bank-soal/(:num)/soal/(:num)/revision', $liveEdit . 'revision/$1/$2', $examFilter);
        $routes->post('bank-soal/(:num)/soal/(:num)/void', $liveEdit . 'void/$1/$2', $examFilter);

        $routes->get(
            'users',
            'Manager\\System\\ManagerUserController::list',
            ['filter' => 'manager-role:system.users.manage,api']
        );

        $routes->post(
            'users',
            'Manager\\System\\ManagerUserController::create',
            ['filter' => 'manager-role:system.users.manage,api']
        );
        $settings = 'Api\\Manager\\System\\SettingsController::';
        $settingsFilter = ['filter' => 'manager-role:system.settings.manage,api'];
        $routes->get('settings/academic', $settings . 'index', $settingsFilter);
        $routes->put('settings/academic', $settings . 'update', $settingsFilter);
        $cardIdentity = 'Api\\Manager\\System\\CardIdentityController::';
        $routes->get('settings/card-identity', $cardIdentity . 'index', $settingsFilter);
        $routes->post('settings/card-identity', $cardIdentity . 'update', $settingsFilter);
    }
);
