<?php
// app/Database/Migrations/2026-11-16-000002_AddProofToSubmission.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProofToSubmission extends Migration
{
    public function up()
    {
        $this->forge->addColumn('submissiontype', [
            'ProofRequired' => [
                'type'    => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
                'after'   => 'Description',
            ],
        ]);
        $this->forge->addColumn('submission', [
            'Proof' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'Description',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('submissiontype', 'ProofRequired');
        $this->forge->dropColumn('submission', 'Proof');
    }
}