<?php
// app/Controllers/DashboardController.php
namespace App\Controllers;

use CodeIgniter\RESTful\ResourceController;

class DashboardController extends ResourceController
{
    protected $format = 'json';

    // GET /dashboard/admin-stats — Admin-only (route it under adminOnly)
  public function adminStats()
{
    $db = \Config\Database::connect();
    $since = date('Y-m-d H:i:s', strtotime('-30 days'));

    $personnelActive = $db->table('Personnel')->where('IsActive', 1)->countAllResults();

    $submissionTotal = $db->table('Submission')->where('DateCreated >=', $since)->countAllResults();
    $submissionPending = $db->table('Submission')->where('DateCreated >=', $since)->where('Status', 'Pending')->countAllResults();
    $submissionApproved = $db->table('Submission')->where('DateCreated >=', $since)->where('Status', 'Approved')->countAllResults();
    $submissionRejected = $db->table('Submission')->where('DateCreated >=', $since)->where('Status', 'Rejected')->countAllResults();

    $assignmentTotal = $db->table('Assignment')->where('DateCreated >=', $since)->countAllResults();
    $assignmentVerified = $db->table('Assignment')->where('DateCreated >=', $since)->where('Status', 'Verified')->countAllResults();
    $assignmentInProgress = $db->table('Assignment')
        ->where('DateCreated >=', $since)
        ->whereIn('Status', ['Assigned', 'InProgress', 'Completed'])
        ->countAllResults();

    $recentSubmissions = $db->table('Submission')
        ->select("Title, DateCreated as DateCreated, 'Submission' as Type")
        ->orderBy('DateCreated', 'DESC')->limit(5)->get()->getResultArray();

    $recentAssignments = $db->table('Assignment')
        ->select("Title, DateCreated as DateCreated, 'Assignment' as Type")
        ->orderBy('DateCreated', 'DESC')->limit(5)->get()->getResultArray();

    $recent = array_merge($recentSubmissions, $recentAssignments);
    usort($recent, fn($a, $b) => strtotime($b['DateCreated']) <=> strtotime($a['DateCreated']));
    $recent = array_slice($recent, 0, 5);

    return $this->respond([
        'status' => 'success',
        'data' => [
            'personnelActive' => $personnelActive,
            'periodDays' => 30,
            'submission' => [
                'total' => $submissionTotal,
                'pending' => $submissionPending,
                'approved' => $submissionApproved,
                'rejected' => $submissionRejected,
            ],
            'assignment' => [
                'total' => $assignmentTotal,
                'verified' => $assignmentVerified,
                'inProgress' => $assignmentInProgress,
            ],
            'recentActivity' => $recent,
        ],
    ]);
}
}