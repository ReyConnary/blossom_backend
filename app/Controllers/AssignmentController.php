<?php

namespace App\Controllers;

use App\Models\AssignmentModel;
use CodeIgniter\RESTful\ResourceController;
use App\Models\PersonnelModel;

class AssignmentController extends ResourceController
{
    protected $format = 'json';

    public function create()
    {
        // unchanged — creation has no race risk, there's nothing to race against yet
        $model = new AssignmentModel();
$input = $this->request->getJSON(true);
$deadline = $input['Deadline'] ?? null;
        $issuerId    = $this->request->getVar('IssuerID');
        $receiverId  = $this->request->getVar('ReceiverID');
        $title       = $this->request->getVar('Title');
        $description = $this->request->getVar('Description');
        $proofRequired = filter_var(
            $this->request->getVar('CompletionProofRequired'),
            FILTER_VALIDATE_BOOLEAN
        );

        if (empty($issuerId) || empty($receiverId) || empty($title)) {
            return $this->failValidationErrors('IssuerID, ReceiverID, and Title are required');
        }

        $data = [
            'IssuerID'                => $issuerId,
            'ReceiverID'              => $receiverId,
            'Title'                   => $title,
            'Description'             => $description,
            'CompletionProof'         => null,
            'CompletionProofRequired' => $proofRequired,
            'IsOverride'              => false,
            'Status'                  => 'Assigned',
            'DateCreated'             => date('Y-m-d H:i:s'),
            'DateFinished'            => null,
            'Deadline'                => $deadline,
        ];

        $id = $model->insert($data, true);
        return $this->respondCreated(['AssignmentID' => $id]);
    }

    public function start($assignmentId = null)
    {
        $model = new AssignmentModel();
        $assignment = $model->find($assignmentId);

        if ($assignment === null) {
            return $this->failNotFound('Assignment not found');
        }

        if ($assignment['Status'] !== 'Assigned') {
            return $this->fail(
                "Transisi tidak valid: Assignment harus berstatus 'Assigned' untuk memulai pengerjaan",
                409
            );
        }

        $db = \Config\Database::connect();
        $db->table('Assignment') // verify this table name matches your schema
            ->where('AssignmentID', $assignmentId)
            ->where('Status', 'Assigned')
            ->update(['Status' => 'InProgress']);

        if ($db->affectedRows() === 0) {
            return $this->fail('Assignment sudah diproses oleh permintaan lain', 409);
        }

        return $this->respond(['message' => 'Assignment started', 'Status' => 'InProgress']);
    }

    public function complete($assignmentId = null)
    {
        $model = new AssignmentModel();
        $assignment = $model->find($assignmentId);

        if ($assignment === null) {
            return $this->failNotFound('Assignment not found');
        }

        if ($assignment['Status'] !== 'InProgress') {
            return $this->fail(
                "Transisi tidak valid: Assignment harus berstatus 'InProgress' untuk ditandai selesai",
                409
            );
        }

        $proofPath = $assignment['CompletionProof'];

        $file = $this->request->getFile('proof');
        if ($file !== null && $file->isValid() && ! $file->hasMoved()) {
            $newName = $file->getRandomName();
            $file->move(WRITEPATH . 'uploads/assignments', $newName);
            $proofPath = $newName;
        }

        if ($assignment['CompletionProofRequired'] && empty($proofPath)) {
            return $this->fail('Bukti penyelesaian wajib diunggah untuk Assignment ini', 400);
        }

        $db = \Config\Database::connect();
        $db->table('Assignment')
            ->where('AssignmentID', $assignmentId)
            ->where('Status', 'InProgress')
            ->update([
                'Status'          => 'Completed',
                'CompletionProof' => $proofPath,
            ]);

        if ($db->affectedRows() === 0) {
            return $this->fail('Assignment sudah diproses oleh permintaan lain', 409);
        }

        return $this->respond(['message' => 'Assignment marked complete', 'Status' => 'Completed']);
    }

    public function verify($assignmentId = null)
    {
        $model = new AssignmentModel();
        $assignment = $model->find($assignmentId);

        if ($assignment === null) {
            return $this->failNotFound('Assignment not found');
        }

        if ($assignment['Status'] !== 'Completed') {
            return $this->fail(
                "Transisi tidak valid: Assignment harus berstatus 'Completed' untuk diverifikasi",
                409
            );
        }

        $deciderId = $this->request->getVar('PersonnelID');
        if ((int) $deciderId !== (int) $assignment['IssuerID']) {
            return $this->fail('Hanya Issuer asli yang dapat memverifikasi Assignment ini', 403);
        }

        $db = \Config\Database::connect();
        $db->table('Assignment')
            ->where('AssignmentID', $assignmentId)
            ->where('Status', 'Completed')
            ->update([
                'Status'       => 'Verified',
                'DateFinished' => date('Y-m-d H:i:s'),
            ]);

        if ($db->affectedRows() === 0) {
            return $this->fail('Assignment sudah diproses oleh permintaan lain', 409);
        }

        return $this->respond(['message' => 'Assignment verified', 'Status' => 'Verified']);
    }

public function reject($assignmentId = null)
{
    $model = new AssignmentModel();
    $assignment = $model->find($assignmentId);

    if ($assignment === null) {
        return $this->failNotFound('Assignment not found');
    }

    if ($assignment['Status'] !== 'Completed') {
        return $this->fail(
            "Transisi tidak valid: Assignment harus berstatus 'Completed' untuk ditolak",
            409
        );
    }

    $deciderId = $this->request->getVar('PersonnelID');
    if ((int) $deciderId !== (int) $assignment['IssuerID']) {
        return $this->fail('Hanya Issuer asli yang dapat menolak Assignment ini', 403);
    }

    $reason = $this->request->getVar('Reason');
    if (empty(trim((string) $reason))) {
        return $this->failValidationErrors('Alasan penolakan wajib diisi');
    }

    $db = \Config\Database::connect();
    $db->table('Assignment')
        ->where('AssignmentID', $assignmentId)
        ->where('Status', 'Completed')
        ->update(['Status' => 'Rejected', 'RejectReason' => $reason]);

    if ($db->affectedRows() === 0) {
        return $this->fail('Assignment sudah diproses oleh permintaan lain', 409);
    }

    return $this->respond(['message' => 'Assignment rejected', 'Status' => 'Rejected']);
}

    public function resubmit($assignmentId = null)
    {
        $model = new AssignmentModel();
        $assignment = $model->find($assignmentId);

        if ($assignment === null) {
            return $this->failNotFound('Assignment not found');
        }

        if ($assignment['Status'] !== 'Rejected') {
            return $this->fail(
                "Transisi tidak valid: Assignment harus berstatus 'Rejected' untuk diajukan ulang",
                409
            );
        }

        $db = \Config\Database::connect();
        $db->table('Assignment')
            ->where('AssignmentID', $assignmentId)
            ->where('Status', 'Rejected')
            ->update(['Status' => 'InProgress']);

        if ($db->affectedRows() === 0) {
            return $this->fail('Assignment sudah diproses oleh permintaan lain', 409);
        }

        return $this->respond(['message' => 'Assignment resubmitted', 'Status' => 'InProgress']);
    }

    // Read endpoints unchanged — no race risk on reads
    public function forReceiver($personnelId = null)
    {
        $model = new AssignmentModel();
        $model->refreshLateStatus(); // runs the automatic check before returning data
        return $this->respond($model->forReceiver((int) $personnelId));
    }

    public function forIssuer($personnelId = null)
    {
        $model = new AssignmentModel();
        $model->refreshLateStatus(); // runs the automatic check before returning data
        return $this->respond($model->forIssuer((int) $personnelId));
    }

    public function pendingVerification($personnelId = null)
    {
        $model = new AssignmentModel();
        $model->refreshLateStatus(); // runs the automatic check before returning data
        return $this->respond($model->pendingVerificationFor((int) $personnelId));
    }

    public function proof($filename = null)
    {
        $path = WRITEPATH . 'uploads/assignments/' . $filename;
        if (!file_exists($path)) {
            return $this->failNotFound('Proof image not found');
        }
        return $this->response->download($path, null, true);
    }

// GET /assignments/all-pending
// Master sees every assignment awaiting verification.
public function allPending()
{
    if (! $this->isMaster()) {
        return $this->fail('Master access required', 403);
    }

    $model = new AssignmentModel();

    return $this->respond($model->allPendingVerification());
}


// POST /assignments/{id}/override
// Master can override the Issuer's verification decision.
public function override($assignmentId = null)
{
    if (! $this->isMaster()) {
        return $this->fail('Master access required', 403);
    }

    $model = new AssignmentModel();
    $assignment = $model->find($assignmentId);

    if ($assignment === null) {
        return $this->failNotFound('Assignment not found');
    }

    if ($assignment['Status'] !== 'Completed') {
        return $this->fail(
            'Hanya Assignment berstatus Completed yang dapat di-override',
            409
        );
    }

    $decision = $this->request->getVar('Decision');
    $reason = trim((string) $this->request->getVar('Reason'));

    if (! in_array($decision, ['Verified', 'Rejected'], true)) {
        return $this->failValidationErrors(
            "Decision must be 'Verified' or 'Rejected'"
        );
    }

    if ($decision === 'Rejected' && $reason === '') {
        return $this->failValidationErrors('Alasan penolakan wajib diisi');
    }

    $update = [
        'Status'       => $decision,
        'IsOverride'   => true,
        'DateFinished' => date('Y-m-d H:i:s'),
    ];

    if ($decision === 'Rejected') {
        $update['RejectReason'] = $reason;
    } else {
        $update['RejectReason'] = null;
    }

    $db = \Config\Database::connect();

    $db->table('Assignment')
        ->where('AssignmentID', $assignmentId)
        ->where('Status', 'Completed')
        ->update($update);

    if ($db->affectedRows() === 0) {
        return $this->fail(
            'Assignment sudah diproses oleh permintaan lain',
            409
        );
    }

    return $this->respond([
        'message' => 'Assignment ' . strtolower($decision) . ' by Master override',
        'Status' => $decision,
        'IsOverride' => true,
    ]);
}


// Check the authenticated JWT user's current database clearance.
private function isMaster(): bool
{
    $personnelId = $this->request->personnelId ?? null;

    if (empty($personnelId)) {
        return false;
    }

    $personnel = (new PersonnelModel())->find($personnelId);

    return $personnel !== null
        && (int) $personnel['ClearanceID'] === 3
        && (bool) $personnel['IsActive'];
}
}