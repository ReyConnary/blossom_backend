<?php

namespace App\Controllers;

use App\Models\PersonnelModel;
use App\Models\SubmissionModel;
use App\Models\AssignmentModel;
use App\Services\ApprovalRoutingService;
use CodeIgniter\RESTful\ResourceController;

class PersonnelController extends ResourceController
{
    protected $format = 'json';

    // =====================================================
    // GET /personnel
    // Full Personnel list for Admin's account-management table.
    // Includes ClearanceName, excludes Password.
    // =====================================================
    public function index()
    {
        $model = new PersonnelModel();
        return $this->respond($model->allWithClearanceName());
    }

    // =====================================================
    // GET /personnel/{id}
    // =====================================================
    public function show($id = null)
    {
        $model = new PersonnelModel();
        $personnel = $model->findSafe((int) $id);

        if ($personnel === null) {
            return $this->failNotFound('Personnel not found');
        }

        return $this->respond($personnel);
    }

    // =====================================================
    // GET /personnel/subordinates/{supervisorId}
    // Active Personnel who directly report to this supervisor —
    // used to populate the Receiver dropdown when an Issuer creates
    // a new Assignment, so only their own direct reports are selectable.
    // =====================================================
    public function subordinates($supervisorId = null)
    {
        $model = new PersonnelModel();
        $subordinates = $model->where('SupervisorID', $supervisorId)
            ->where('IsActive', true)
            ->orderBy('FullName', 'ASC')
            ->findAll();

        return $this->respond($subordinates);
    }

    // =====================================================
    // POST /personnel
    // Admin creates a new Personnel account (sets password here).
    // =====================================================
    public function create()
    {
        $model = new PersonnelModel();

        $fullName     = $this->request->getVar('FullName');
        $email        = $this->request->getVar('Email');
        $password     = $this->request->getVar('Password');
        $clearanceId  = $this->request->getVar('ClearanceID');
        $supervisorId = $this->request->getVar('SupervisorID'); // nullable
        $phoneNo      = $this->request->getVar('PhoneNo');
        $dateJoined   = $this->request->getVar('DateJoined');

        if (empty($fullName) || empty($email) || empty($password) || empty($clearanceId) || empty($dateJoined)) {
            return $this->failValidationErrors(
                'FullName, Email, Password, ClearanceID, and DateJoined are required'
            );
        }

        // Prevent duplicate email, since login looks Personnel up by email
        if ($model->where('Email', $email)->countAllResults() > 0) {
            return $this->fail('Email sudah terdaftar', 409);
        }

        $data = [
            'SupervisorID' => $supervisorId ?: null,
            'ClearanceID'  => $clearanceId,
            'FullName'     => $fullName,
            'PhoneNo'      => $phoneNo,
            'Email'        => $email,
            'Password'     => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            'DateJoined'   => $dateJoined,
            'DateLeave'    => null,
            'IsActive'     => true,
        ];

        $id = $model->insert($data, true);
        return $this->respondCreated(['PersonnelID' => $id]);
    }

    // =====================================================
    // PUT /personnel/{id}
    // Admin updates an existing Personnel's details/role.
    // Password is only re-hashed and updated if a new one is provided —
    // omit it in the request to leave the existing password unchanged.
    // =====================================================
    public function update($id = null)
    {
        $model = new PersonnelModel();
        $existing = $model->find($id);

        if ($existing === null) {
            return $this->failNotFound('Personnel not found');
        }

        $data = [];

        foreach (['FullName', 'PhoneNo', 'Email', 'ClearanceID', 'SupervisorID', 'DateJoined'] as $field) {
            $value = $this->request->getVar($field);
            if ($value !== null) {
                $data[$field] = $value;
            }
        }

        $newPassword = $this->request->getVar('Password');
        if (! empty($newPassword)) {
            $data['Password'] = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        }

        if (empty($data)) {
            return $this->failValidationErrors('No fields provided to update');
        }

        $model->update($id, $data);
        return $this->respondUpdated(['message' => 'Personnel updated']);
    }

    // =====================================================
    // PUT /personnel/{id}/deactivate
    // Admin deactivates a Personnel. Blocked if this Personnel still has:
    //   - active Assignments as Issuer (not Verified/Rejected), or
    //   - Submissions currently pending their decision as the routed approver.
    // Matches the deactivation guard rails locked in during logical design.
    // =====================================================
    public function deactivate($id = null)
    {
        $model = new PersonnelModel();
        $personnel = $model->find($id);

        if ($personnel === null) {
            return $this->failNotFound('Personnel not found');
        }

        $submissionModel = new SubmissionModel();
        $hasOwnPending = $submissionModel->where('PersonnelID', $id)->where('Status', 'Pending')->countAllResults() > 0;
        if ($hasOwnPending) {
            return $this->fail(
                'Personnel masih memiliki Pengajuan miliknya sendiri yang berstatus Pending — selesaikan terlebih dahulu',
                409
            );
        }

        $assignmentModel = new AssignmentModel();
        $hasActiveAsReceiver = $assignmentModel
            ->where('ReceiverID', $id)
            ->whereIn('Status', ['Assigned', 'InProgress', 'Completed'])
            ->countAllResults() > 0;
        if ($hasActiveAsReceiver) {
            return $this->fail(
                'Personnel masih memiliki Assignment aktif sebagai Receiver — selesaikan terlebih dahulu',
                409
            );
        }

        if ($this->hasPendingApprovalsAsApprover((int) $id)) {
            return $this->fail(
                'Personnel masih memiliki Pengajuan yang menunggu keputusannya — selesaikan terlebih dahulu',
                409
            );
        }

        $model->update($id, ['IsActive' => false]);
        return $this->respondUpdated(['message' => 'Personnel deactivated']);
    }

    private function hasPendingApprovalsAsApprover(int $personnelId): bool
    {
        $submissionModel = new SubmissionModel();
        $routingService  = new ApprovalRoutingService();

        $pending = $submissionModel->where('Status', 'Pending')->findAll();

        foreach ($pending as $submission) {
            $routing = $routingService->findApprover(
                (int) $submission['PersonnelID'],
                (int) $submission['SubmissionTypeID'],
                (int) $submission['CurrentStep']
            );

            $authorized = $routing['personnel'];
            if ($authorized !== null && (int) $authorized['PersonnelID'] === $personnelId) {
                return true;
            }
        }

        return false;
    }

    public function uploadPicture($id = null)
{
    $model = new PersonnelModel();
    $personnel = $model->find($id);

    if ($personnel === null) {
        return $this->failNotFound('Personnel not found');
    }

    $file = $this->request->getFile('Picture');

    if (!$file || !$file->isValid()) {
        return $this->fail('A valid image file is required', 400);
    }

    if (!in_array($file->getClientMimeType(), ['image/jpeg', 'image/png', 'image/webp'])) {
        return $this->fail('Only JPEG, PNG, or WEBP images are allowed', 400);
    }

    // Delete old picture file if one exists, to avoid orphaned files piling up
    if (!empty($personnel['Picture'])) {
        $oldPath = WRITEPATH . 'uploads/personnel/' . $personnel['Picture'];
        if (file_exists($oldPath)) {
            unlink($oldPath);
        }
    }

    $newName = $file->getRandomName(); // avoids collisions/overwrites, avoids trusting client filename
    $file->move(WRITEPATH . 'uploads/personnel', $newName);

    $model->update($id, ['Picture' => $newName]);

    return $this->respondUpdated(['message' => 'Picture updated', 'Picture' => $newName]);
}

public function picture($filename = null)
{
    $path = WRITEPATH . 'uploads/personnel/' . $filename;
    if (!file_exists($path)) {
        return $this->failNotFound('Image not found');
    }
    return $this->response->download($path, null, true); // true = inline, so it displays not downloads
}
}
