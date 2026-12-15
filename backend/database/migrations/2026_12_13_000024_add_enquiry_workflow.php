<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_enquiries', function (Blueprint $t) {
            $t->string('crm_status', 20)->default('new')->index();
            $t->dateTime('follow_up_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('public_enquiries', fn (Blueprint $t) => $t->dropColumn(['crm_status', 'follow_up_at']));
    }
};
