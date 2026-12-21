<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'video_path')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->string('video_path')->nullable()->after('ai_reply_notes');
            });
        }

        if (! Schema::hasColumn('categories', 'video_prompt')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->text('video_prompt')->nullable()->after('ai_reply_notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'video_path')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('video_path');
            });
        }

        if (Schema::hasColumn('categories', 'video_prompt')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->dropColumn('video_prompt');
            });
        }
    }
};
