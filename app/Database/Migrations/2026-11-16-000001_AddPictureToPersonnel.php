<?php
// app/Database/Migrations/2026-11-16-000001_AddPictureToPersonnel.php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPictureToPersonnel extends Migration
{
    public function up()
    {
        $this->forge->addColumn('personnel', [
            'Picture' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true, // no picture = null, show a default avatar client-side
                'after'      => 'PhoneNo',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('personnel', 'Picture');
    }
}