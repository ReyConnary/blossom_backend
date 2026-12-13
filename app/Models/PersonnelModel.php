<?php

namespace App\Models;

use CodeIgniter\Model;

class PersonnelModel extends Model
{
    protected $table            = 'Personnel';
    protected $primaryKey       = 'PersonnelID';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'SupervisorID',
        'ClearanceID',
        'FullName',
        'PhoneNo',
        'Email',
        'Password',
        'DateJoined',
        'DateLeave',
        'IsActive',
        'Picture',
    ];

    // Find the Personnel record that is designated as Master
    // (highest ClearanceRank). Used as the escalation fallback target.
    public function findMaster(): ?array
    {
    return $this->where('ClearanceID', 3) // Master's actual ClearanceID — confirm this matches your clearance table
        ->where('IsActive', true)
        ->first();
    }

    // Admin list view — includes ClearanceName for display, excludes Password.
    public function allWithClearanceName(): array
    {
        $rows = $this->select('Personnel.*, Clearance.ClearanceName')
            ->join('Clearance', 'Clearance.ClearanceID = Personnel.ClearanceID')
            ->orderBy('Personnel.FullName', 'ASC')
            ->findAll();

        return array_map(fn ($row) => $this->stripPassword($row), $rows);
    }

    public function findSafe(int $personnelId): ?array
    {
        $row = $this->find($personnelId);
        return $row === null ? null : $this->stripPassword($row);
    }

    private function stripPassword(array $row): array
    {
        unset($row['Password']);
        return $row;
    }
}
