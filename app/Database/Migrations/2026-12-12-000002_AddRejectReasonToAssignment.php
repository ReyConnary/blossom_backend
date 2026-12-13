<?php
// app/Database/Migrations/2026-12-12-000002_AddRejectReasonToAssignment.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRejectReasonToAssignment extends Migration
{
    public function up()
    {
        $this->forge->addColumn('assignment', [
            'RejectReason' => [
                'type' => 'VARCHAR',
                'constraint' => 500,
                'null' => true,
                'after' => 'Deadline',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('assignment', 'RejectReason');
    }
}