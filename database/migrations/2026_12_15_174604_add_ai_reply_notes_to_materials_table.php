<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('materials', 'ai_reply_notes')) {
            Schema::table('materials', function (Blueprint $table) {
                $table->text('ai_reply_notes')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('materials', 'ai_reply_notes')) {
            Schema::table('materials', function (Blueprint $table) {
                $table->dropColumn('ai_reply_notes');
            });
        }
    }
};
