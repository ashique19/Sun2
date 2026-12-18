<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_tags')) {
            Schema::create('product_tags', function (Blueprint $table) {
                $table->id();
                $table->string('group', 64)->default('material')->index();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('ai_reply_notes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('product_product_tag')) {
            Schema::create('product_product_tag', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('product_tag_id')->constrained('product_tags')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['product_id', 'product_tag_id']);
            });
        }

        if (! Schema::hasTable('category_tag_replies')) {
            Schema::create('category_tag_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->foreignId('product_tag_id')->constrained('product_tags')->cascadeOnDelete();
                $table->text('ai_reply_notes')->nullable();
                $table->timestamps();

                $table->unique(['category_id', 'product_tag_id']);
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'ai_reply_notes')) {
            Schema::table('products', function (Blueprint $table) {
                $table->text('ai_reply_notes')->nullable();
            });
        }

        // Migrate existing Material Q&A notes and product-material links into Material tags.
        if (Schema::hasTable('materials') && Schema::hasColumn('materials', 'ai_reply_notes')) {
            $materials = DB::table('materials')
                ->whereNotNull('ai_reply_notes')
                ->where('ai_reply_notes', '!=', '')
                ->get();

            foreach ($materials as $material) {
                $baseSlug = Str::slug((string) $material->name) ?: 'material-'.$material->id;
                $slug = $baseSlug;
                $suffix = 2;
                while (DB::table('product_tags')->where('slug', $slug)->exists()) {
                    $slug = $baseSlug.'-'.$suffix++;
                }

                $tagId = DB::table('product_tags')->insertGetId([
                    'group' => 'material',
                    'name' => $material->name,
                    'slug' => $slug,
                    'ai_reply_notes' => $material->ai_reply_notes,
                    'sort_order' => 0,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if (Schema::hasTable('product_materials')) {
                    $productIds = DB::table('product_materials')
                        ->where('material_id', $material->id)
                        ->pluck('product_id');

                    foreach ($productIds as $productId) {
                        DB::table('product_product_tag')->insertOrIgnore([
                            'product_id' => $productId,
                            'product_tag_id' => $tagId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'ai_reply_notes')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('ai_reply_notes');
            });
        }

        Schema::dropIfExists('category_tag_replies');
        Schema::dropIfExists('product_product_tag');
        Schema::dropIfExists('product_tags');
    }
};
