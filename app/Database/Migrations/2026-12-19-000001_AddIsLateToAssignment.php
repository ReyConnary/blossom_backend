<?php
// app/Database/Migrations/2026-12-19-000001_AddIsLateToAssignment.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddIsLateToAssignment extends Migration
{
    public function up()
    {
        $this->forge->addColumn('assignment', [
            'IsLate' => [
                'type' => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
                'after' => 'Deadline',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('assignment', 'IsLate');
    }
}