<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTestSetIdToSoftwareTable extends Migration
{
    public function up()
    {
        Schema::table('software', function (Blueprint $table) {
            $table->string('test_set_id')->nullable()->after('pin');
        });
    }

    public function down()
    {
        Schema::table('software', function (Blueprint $table) {
            $table->dropColumn('test_set_id');
        });
    }
}
