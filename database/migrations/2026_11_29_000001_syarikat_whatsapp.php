<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nombor WhatsApp pengurusan — butang "Maklumkan pengurusan" untuk bayaran Menunggu.
        Schema::table('syarikat', function (Blueprint $table) {
            $table->string('whatsapp', 20)->default('')->after('zon_waktu');
        });
    }

    public function down(): void
    {
        Schema::table('syarikat', fn (Blueprint $t) => $t->dropColumn('whatsapp'));
    }
};
