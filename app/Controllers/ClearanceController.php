<?php

namespace App\Controllers;

use App\Models\ClearanceModel;
use CodeIgniter\RESTful\ResourceController;

class ClearanceController extends ResourceController
{
    protected $format = 'json';

    // GET /clearances — for Admin dropdowns when assigning a role
    public function index()
    {
        $model = new ClearanceModel();
        return $this->respond($model->orderBy('ClearanceRank', 'ASC')->findAll());
    }
}
