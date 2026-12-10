<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'video_url')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->string('video_url', 500)->nullable()->after('description');
            });
        }

        if (Schema::hasTable('social_posts')) {
            Schema::table('social_posts', function (Blueprint $table): void {
                if (! Schema::hasColumn('social_posts', 'video_path')) {
                    $table->string('video_path', 500)->nullable()->after('collage_path');
                }
                if (! Schema::hasColumn('social_posts', 'video_url')) {
                    $table->string('video_url', 500)->nullable()->after('video_path');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'video_url')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropColumn('video_url');
            });
        }

        if (Schema::hasTable('social_posts')) {
            Schema::table('social_posts', function (Blueprint $table): void {
                $cols = array_values(array_filter(
                    ['video_path', 'video_url'],
                    static fn (string $col): bool => Schema::hasColumn('social_posts', $col),
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
