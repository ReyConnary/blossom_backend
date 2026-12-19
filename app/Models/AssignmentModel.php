<?php

namespace App\Models;

use CodeIgniter\Model;

class AssignmentModel extends Model
{
    protected $table            = 'Assignment';
    protected $primaryKey       = 'AssignmentID';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'IssuerID',
        'ReceiverID',
        'Title',
        'Description',
        'CompletionProof',
        'CompletionProofRequired',
        'IsOverride',
        'Status',
        'DateCreated',
        'DateFinished',
        'Deadline',
        'RejectReason',
        'IsLate',
    ];

    // Assignments given TO a Receiver (Pekerja's own task list)
    public function forReceiver(int $personnelId): array
    {
        return $this->where('ReceiverID', $personnelId)
            ->orderBy('DateCreated', 'DESC')
            ->findAll();
    }

    // Assignments given BY an Issuer (Manager's own "assigned by me" list)
    public function forIssuer(int $personnelId): array
    {
        return $this->where('IssuerID', $personnelId)
            ->orderBy('DateCreated', 'DESC')
            ->findAll();
    }

    // Assignments awaiting THIS Issuer's verification (Status = Completed)
    public function pendingVerificationFor(int $issuerId): array
    {
        return $this->where('IssuerID', $issuerId)
            ->where('Status', 'Completed')
            ->orderBy('DateCreated', 'ASC')
            ->findAll();
    }

    // Guard-rail check: does this Personnel have any Assignment as Issuer
    // that is NOT in a terminal state (Verified/Rejected)? Used before
    // allowing deactivation, per the business rule locked in BAB II.
    public function hasActiveAssignmentsAsIssuer(int $personnelId): bool
    {
        return $this->where('IssuerID', $personnelId)
            ->whereNotIn('Status', ['Verified', 'Rejected'])
            ->countAllResults() > 0;
    }

public function allPendingVerification(): array
{
    return $this->where('Status', 'Completed')
        ->orderBy('DateCreated', 'ASC')
        ->findAll();
}

public function refreshLateStatus(): void
{
    $db = \Config\Database::connect();
    $today = date('Y-m-d');

    $db->table('Assignment')
        ->where('Deadline <', $today)
        ->where('IsLate', 0)
        ->where('Status !=', 'Verified')
        ->update(['IsLate' => 1]);
}
}
