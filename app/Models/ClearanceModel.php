<?php

namespace App\Models;

use CodeIgniter\Model;

class ClearanceModel extends Model
{
    protected $table            = 'Clearance';
    protected $primaryKey       = 'ClearanceID';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'ClearanceName',
        'ClearanceRank',
    ];
}
