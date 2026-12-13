<?php
// app/Database/Migrations/2026-12-12-000001_AddReasonToApprovalHistory.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReasonToApprovalHistory extends Migration
{
    public function up()
    {
        $this->forge->addColumn('approvalhistory', [
            'Reason' => [
                'type' => 'VARCHAR',
                'constraint' => 500,
                'null' => true, // only required when Decision = Rejected, enforced in controller
                'after' => 'Decision',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('approvalhistory', 'Reason');
    }
}