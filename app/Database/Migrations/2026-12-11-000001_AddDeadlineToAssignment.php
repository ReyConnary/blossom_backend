<?php
// app/Database/Migrations/2026-12-11-000001_AddDeadlineToAssignment.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDeadlineToAssignment extends Migration
{
    public function up()
    {
        $this->forge->addColumn('assignment', [
            'Deadline' => [
                'type' => 'DATE',
                'null' => true, // nullable — existing assignments won't have one, and it may be optional going forward
                'after' => 'Description',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('assignment', 'Deadline');
    }
}