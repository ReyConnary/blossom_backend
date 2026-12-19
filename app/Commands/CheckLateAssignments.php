<?php
// app/Commands/CheckLateAssignments.php
namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class CheckLateAssignments extends BaseCommand
{
    protected $group       = 'Blossom';
    protected $name        = 'assignments:check-late';
    protected $description = 'Marks Assignments as late if their Deadline has passed and they are not yet Verified.';

    public function run(array $params)
    {
        $db = \Config\Database::connect();
        $today = date('Y-m-d');

        $builder = $db->table('Assignment');
        $builder->where('Deadline <', $today)
                ->where('IsLate', 0)
                ->where('Status !=', 'Verified')
                ->update(['IsLate' => 1]);

        CLI::write('Checked and marked late assignments as of ' . $today, 'green');
    }
}