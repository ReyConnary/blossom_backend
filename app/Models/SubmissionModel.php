<?php

namespace App\Models;

use CodeIgniter\Model;

class SubmissionModel extends Model
{
    protected $table            = 'Submission';
    protected $primaryKey       = 'SubmissionID';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'SubmissionTypeID',
        'PersonnelID',
        'CurrentStep',
        'Title',
        'Description',
        'Status',
        'DateCreated',
        'DateFinished',
        'Proof'
    ];

    // All Submissions created by a given Pekerja
    public function forPersonnel(int $personnelId): array
    {
        return $this->where('PersonnelID', $personnelId)
            ->orderBy('DateCreated', 'DESC')
            ->findAll();
    }

    // All Submissions a given Personnel has EVER had a hand in deciding
    // (approve/reject/override), with each Submission's CURRENT status —
    // not the historical snapshot from when they decided. Used for an
    // Approver's "history of everything I've touched" view.
    public function everDecidedBy(int $personnelId): array
    {
        $submissionIds = $this->db->table('ApprovalHistory')
            ->select('SubmissionID')
            ->where('PersonnelID', $personnelId)
            ->distinct()
            ->get()
            ->getResultArray();

        $ids = array_column($submissionIds, 'SubmissionID');
        if (empty($ids)) {
            return [];
        }

        return $this->whereIn('SubmissionID', $ids)
            ->orderBy('DateCreated', 'DESC')
            ->findAll();
    }
}
