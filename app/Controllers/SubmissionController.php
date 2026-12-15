<?php

namespace App\Controllers;

use App\Models\SubmissionModel;
use App\Models\SubmissionTypeModel;
use App\Models\ApprovalStepModel;
use App\Models\ApprovalHistoryModel;
use App\Models\PersonnelModel;
use App\Services\ApprovalRoutingService;
use CodeIgniter\RESTful\ResourceController;

class SubmissionController extends ResourceController
{
    protected $format = 'json';

    // =====================================================
    // POST /submissions
    // Pekerja creates a Submission against an existing SubmissionType
    // =====================================================
public function create()
{
    $submissionModel     = new SubmissionModel();
    $submissionTypeModel = new SubmissionTypeModel();

    $submissionTypeId = $this->request->getVar('SubmissionTypeID');
    $personnelId      = $this->request->getVar('PersonnelID');
    $title            = $this->request->getVar('Title');
    $description      = $this->request->getVar('Description');

    if (empty($submissionTypeId) || empty($personnelId) || empty($title)) {
        return $this->failValidationErrors('SubmissionTypeID, PersonnelID, and Title are required');
    }

    $type = $submissionTypeModel->find($submissionTypeId);
    if ($type === null || ! $type['IsActive']) {
        return $this->fail('SubmissionType tidak ditemukan atau sudah tidak aktif', 400);
    }

    $proofPath = null;
    $file = $this->request->getFile('Proof');
    if ($file !== null && $file->isValid() && ! $file->hasMoved()) {
        $newName = $file->getRandomName();
        $file->move(WRITEPATH . 'uploads/submissions', $newName);
        $proofPath = $newName;
    }

    if ($type['ProofRequired'] && empty($proofPath)) {
        return $this->fail('Bukti/dokumen pendukung wajib diunggah untuk jenis pengajuan ini', 400);
    }

    $data = [
        'SubmissionTypeID' => $submissionTypeId,
        'PersonnelID'      => $personnelId,
        'CurrentStep'      => 1,
        'Title'            => $title,
        'Description'      => $description,
        'Proof'            => $proofPath,
        'Status'           => 'Pending',
        'DateCreated'      => date('Y-m-d H:i:s'),
        'DateFinished'     => null,
    ];

    $id = $submissionModel->insert($data, true);
    return $this->respondCreated(['SubmissionID' => $id]);
}

// GET /submissions/all-pending — EVERY Pending submission system-wide,
// regardless of whose turn it is in the routing chain. Intended for Master's
// override capability, where Master may need to act on a submission that
// hasn't (and may never) route to them normally.
public function allPending()
{
    $model = new SubmissionModel();
    $pending = $model->where('Status', 'Pending')->findAll();
    return $this->respond($pending);
}

public function proof($filename = null)
{
    $path = WRITEPATH . 'uploads/submissions/' . $filename;
    if (!file_exists($path)) {
        return $this->failNotFound('Proof not found');
    }
    return $this->response->download($path, null, true);
}

    // =====================================================
    // POST /submissions/{id}/decision
    // Manager approves or rejects a Submission at its current step.
    // Wraps ApprovalRoutingService, writes ApprovalHistory, advances
    // CurrentStep or finalizes Status.
    // =====================================================
public function decision($submissionId = null)
{
    $submissionModel      = new SubmissionModel();
    $approvalStepModel    = new ApprovalStepModel();
    $approvalHistoryModel = new ApprovalHistoryModel();
    $routingService       = new ApprovalRoutingService();
    $db                   = \Config\Database::connect();
    $decisionInput = $this->request->getVar('Decision');
$deciderId     = $this->request->getVar('PersonnelID');
$isOverride    = (bool) $this->request->getVar('IsOverride') ?: false;
$reason        = $this->request->getVar('Reason'); // add this

if (! in_array($decisionInput, ['Approved', 'Rejected'], true)) {
    return $this->failValidationErrors("Decision must be 'Approved' or 'Rejected'");
}

// add this check, right after the Decision validation
if ($decisionInput === 'Rejected' && empty(trim((string) $reason))) {
    return $this->failValidationErrors('Alasan penolakan wajib diisi');
}

    $submission = $submissionModel->find($submissionId);
    if ($submission === null) {
        return $this->failNotFound('Submission not found');
    }

    if ($submission['Status'] !== 'Pending') {
        return $this->fail('Submission sudah berstatus final, tidak dapat diproses lebih lanjut', 409);
    }

    $decisionInput = $this->request->getVar('Decision');
    $deciderId     = $this->request->getVar('PersonnelID');
    $isOverride    = (bool) $this->request->getVar('IsOverride') ?: false;

    if (! in_array($decisionInput, ['Approved', 'Rejected'], true)) {
        return $this->failValidationErrors("Decision must be 'Approved' or 'Rejected'");
    }

    if (! $isOverride) {
        $routing = $routingService->findApprover(
            (int) $submission['PersonnelID'],
            (int) $submission['SubmissionTypeID'],
            (int) $submission['CurrentStep']
        );

        $authorizedPersonnel = $routing['personnel'];
        if ($authorizedPersonnel === null || (int) $authorizedPersonnel['PersonnelID'] !== (int) $deciderId) {
            return $this->fail('Personnel ini tidak berwenang memutuskan pada tahap ini', 403);
        }
    }

    // The step this decision is "locked" against — captured from our read above.
    // The conditional UPDATEs below re-check both Status and CurrentStep still
    // match this exact snapshot. If a concurrent request already moved the
    // submission, these conditions fail to match any row, affectedRows() is 0,
    // and we bail out instead of silently double-processing.
    $lockedStep = (int) $submission['CurrentStep'];

    $db->transStart();

    if ($decisionInput === 'Rejected') {
        $db->table('Submission')
            ->where('SubmissionID', $submissionId)
            ->where('Status', 'Pending')
            ->where('CurrentStep', $lockedStep)
            ->update([
                'Status'       => 'Rejected',
                'DateFinished' => date('Y-m-d H:i:s'),
            ]);

        if ($db->affectedRows() === 0) {
            $db->transRollback();
            return $this->fail('Submission sudah diproses oleh permintaan lain', 409);
        }

        $approvalHistoryModel->insert([
            'SubmissionID' => $submissionId,
            'PersonnelID'  => $deciderId,
            'StepNumber'   => $lockedStep,
            'Decision'     => $decisionInput,
            'IsOverride'   => $isOverride,
            'DateCreated'  => date('Y-m-d H:i:s'),
            'Reason'       => $reason,
        ]);

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->fail('Gagal memproses keputusan, silakan coba lagi', 500);
        }

        return $this->respond(['message' => 'Submission rejected', 'Status' => 'Rejected']);
    }

    // Approved branch
    $totalSteps = $approvalStepModel->countSteps((int) $submission['SubmissionTypeID']);
    $nextStep   = $lockedStep + 1;

    if ($nextStep > $totalSteps) {
        $db->table('Submission')
            ->where('SubmissionID', $submissionId)
            ->where('Status', 'Pending')
            ->where('CurrentStep', $lockedStep)
            ->update([
                'Status'       => 'Approved',
                'DateFinished' => date('Y-m-d H:i:s'),
            ]);

        if ($db->affectedRows() === 0) {
            $db->transRollback();
            return $this->fail('Submission sudah diproses oleh permintaan lain', 409);
        }

        $approvalHistoryModel->insert([
            'SubmissionID' => $submissionId,
            'PersonnelID'  => $deciderId,
            'StepNumber'   => $lockedStep,
            'Decision'     => $decisionInput,
            'IsOverride'   => $isOverride,
            'DateCreated'  => date('Y-m-d H:i:s'),
        ]);

        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->fail('Gagal memproses keputusan, silakan coba lagi', 500);
        }

        return $this->respond(['message' => 'Submission approved (final)', 'Status' => 'Approved']);
    }

    // approveContinue
    $db->table('Submission')
        ->where('SubmissionID', $submissionId)
        ->where('Status', 'Pending')
        ->where('CurrentStep', $lockedStep)
        ->update(['CurrentStep' => $nextStep]);

    if ($db->affectedRows() === 0) {
        $db->transRollback();
        return $this->fail('Submission sudah diproses oleh permintaan lain', 409);
    }

    $approvalHistoryModel->insert([
        'SubmissionID' => $submissionId,
        'PersonnelID'  => $deciderId,
        'StepNumber'   => $lockedStep,
        'Decision'     => $decisionInput,
        'IsOverride'   => $isOverride,
        'DateCreated'  => date('Y-m-d H:i:s'),
    ]);

    $db->transComplete();

    if ($db->transStatus() === false) {
        return $this->fail('Gagal memproses keputusan, silakan coba lagi', 500);
    }

    return $this->respond([
        'message'     => 'Submission approved, advancing to next step',
        'Status'      => 'Pending',
        'CurrentStep' => $nextStep,
    ]);
}

    // =====================================================
    // GET /submissions/personnel/{personnelId}
    // List Submissions created by a given Pekerja
    // =====================================================
    public function forPersonnel($personnelId = null)
    {
        $model = new SubmissionModel();
        return $this->respond($model->forPersonnel((int) $personnelId));
    }

    // =====================================================
    // GET /submissions/{id}/history
    // View ApprovalHistory for a Submission
    // =====================================================
    public function history($submissionId = null)
    {
        $model = new ApprovalHistoryModel();
        return $this->respond($model->forSubmission((int) $submissionId));
    }

    // =====================================================
    // GET /submissions/decided-by/{personnelId}
    // Full history of every Submission this Personnel has ever decided on
    // (approved, rejected, or overridden), with current status — not just
    // the ones currently pending their decision.
    // =====================================================
    public function decidedBy($personnelId = null)
    {
        $model = new SubmissionModel();
        return $this->respond($model->everDecidedBy((int) $personnelId));
    }

    // =====================================================
    // GET /submissions/pending/{personnelId}
    // List Submissions pending THIS Personnel's decision —
    // i.e. where this Personnel is the currently-authorized approver
    // =====================================================
    public function pendingFor($personnelId = null)
    {
        $submissionModel = new SubmissionModel();
        $routingService  = new ApprovalRoutingService();

        $allPending = $submissionModel->where('Status', 'Pending')->findAll();
        $result = [];

        foreach ($allPending as $submission) {
            $routing = $routingService->findApprover(
                (int) $submission['PersonnelID'],
                (int) $submission['SubmissionTypeID'],
                (int) $submission['CurrentStep']
            );

            $authorizedPersonnel = $routing['personnel'];
            if ($authorizedPersonnel !== null && (int) $authorizedPersonnel['PersonnelID'] === (int) $personnelId) {
                $result[] = $submission;
            }
        }

        return $this->respond($result);
    }

    // SubmissionController.php — add this method
// GET /submissions/{id}/approval-chain
// Resolves, for each ApprovalStep of this Submission's type, who is actually
// the authorized approver along THIS submitter's supervisor chain — same
// logic used by findApprover() for real decisions, exposed read-only here
// so the frontend can show names on the progress ladder.
public function approvalChain($submissionId = null)
{
    $submissionModel = new SubmissionModel();
    $approvalStepModel = new \App\Models\ApprovalStepModel();
    $routingService = new \App\Services\ApprovalRoutingService();

    $submission = $submissionModel->find($submissionId);
    if ($submission === null) {
        return $this->failNotFound('Submission not found');
    }

    $steps = $approvalStepModel
        ->where('SubmissionTypeID', $submission['SubmissionTypeID'])
        ->orderBy('StepNumber', 'ASC')
        ->findAll();

    $chain = [];
    foreach ($steps as $step) {
        $routing = $routingService->findApprover(
            (int) $submission['PersonnelID'],
            (int) $submission['SubmissionTypeID'],
            (int) $step['StepNumber']
        );
        $approver = $routing['personnel'];
        $chain[] = [
            'StepNumber' => (int) $step['StepNumber'],
            'ApproverName' => $approver['FullName'] ?? 'Tidak ditemukan',
            'Escalated' => $routing['escalated'],
        ];
    }

    return $this->respond($chain);
}
}
