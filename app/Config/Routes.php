<?php

use CodeIgniter\Router\RouteCollection;

log_message('error', 'REQUEST URI: ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
log_message('error', 'REQUEST METHOD: ' . ($_SERVER['REQUEST_METHOD'] ?? 'unknown'));

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

    // Login
$routes->post('api/login', '\App\Controllers\Api\AuthController::login');
// $routes->post('api/login', 'Api\AuthController::login');
// $routes->post('api/login', static function () {
//     return 'LOGIN ROUTE MATCHED';
// });
$routes->post('api/test', static function () {
    return 'API ROUTE WORKS';
});
$routes->post('api/refresh', 'Api\AuthController::refresh');
$routes->get('api/uploads/personnel/(:any)', 'PersonnelController::picture/$1');
$routes->get('api/uploads/assignments/(:any)', 'AssignmentController::proof/$1');
$routes->get('api/uploads/submissions/(:any)', 'SubmissionController::proof/$1');

$routes->group('api', ['filter' => 'jwtAuth'], function ($routes) {
$routes->get('personnel/(:num)', 'PersonnelController::show/$1');

    $routes->group('', ['filter' => 'adminOnly'], function ($routes) {
        $routes->get('personnel', 'PersonnelController::index');
        // $routes->get('personnel/(:num)', 'PersonnelController::show/$1');
        // $routes->get('personnel/subordinates/(:num)', 'PersonnelController::subordinates/$1');
        $routes->post('personnel', 'PersonnelController::create');
        $routes->put('personnel/(:num)', 'PersonnelController::update/$1');
        $routes->put('personnel/(:num)/deactivate', 'PersonnelController::deactivate/$1');
        $routes->get('clearances', 'ClearanceController::index');
        $routes->post('personnel/(:num)/picture', 'PersonnelController::uploadPicture/$1');
        $routes->post('submission-types/(:num)/steps', 'ApprovalStepController::create/$1');
        $routes->post('submission-types', 'SubmissionTypeController::create');
        $routes->get('dashboard/admin-stats', 'DashboardController::adminStats');
    });

    // SubmissionType
    $routes->get('submission-types', 'SubmissionTypeController::index');       // active only
    $routes->get('submission-types/all', 'SubmissionTypeController::all');     // all, incl. inactive
    $routes->get('submission-types/(:num)', 'SubmissionTypeController::show/$1');
    $routes->put('submission-types/(:num)/deactivate', 'SubmissionTypeController::deactivate/$1');


    // ApprovalStep (nested under SubmissionType)
    $routes->get('submission-types/(:num)/steps', 'ApprovalStepController::index/$1');
    

    // Submission
    $routes->post('submissions', 'SubmissionController::create');
    $routes->post('submissions/(:num)/decision', 'SubmissionController::decision/$1');
    $routes->get('submissions/personnel/(:num)', 'SubmissionController::forPersonnel/$1');
    $routes->get('submissions/(:num)/history', 'SubmissionController::history/$1');
    $routes->get('submissions/pending/(:num)', 'SubmissionController::pendingFor/$1');
    $routes->get('submissions/decided-by/(:num)', 'SubmissionController::decidedBy/$1');
    $routes->get('submissions/all-pending', 'SubmissionController::allPending');
    $routes->get('submissions/(:num)/approval-chain', 'SubmissionController::approvalChain/$1');

    // Assignment
    $routes->post('assignments', 'AssignmentController::create');
    $routes->post('assignments/(:num)/start', 'AssignmentController::start/$1');
    $routes->post('assignments/(:num)/complete', 'AssignmentController::complete/$1');
    $routes->post('assignments/(:num)/verify', 'AssignmentController::verify/$1');
    $routes->post('assignments/(:num)/reject', 'AssignmentController::reject/$1');
    $routes->post('assignments/(:num)/resubmit', 'AssignmentController::resubmit/$1');
    $routes->get('assignments/receiver/(:num)', 'AssignmentController::forReceiver/$1');
    $routes->get('assignments/issuer/(:num)', 'AssignmentController::forIssuer/$1');
    $routes->get('assignments/pending-verification/(:num)', 'AssignmentController::pendingVerification/$1');
$routes->get(
    'assignments/all-pending',
    'AssignmentController::allPending'
);

$routes->post(
    'assignments/(:num)/override',
    'AssignmentController::override/$1'
);


    // Personnel
    $routes->get('personnel/subordinates/(:num)', 'PersonnelController::subordinates/$1');

});
