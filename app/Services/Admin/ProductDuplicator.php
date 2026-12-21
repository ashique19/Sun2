<?php

namespace App\Services\Admin;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

class ProductDuplicator
{
    public function duplicate(Product $source): Product
    {
        $source->loadMissing(['tags', 'materials', 'costHeads']);

        return DB::transaction(function () use ($source): Product {
            $copy = $source->replicate([
                'slug',
                'sku',
                'priced_image_path',
                'priced_image_layout',
                'video_path',
            ]);

            $copy->name = trim($source->name.' (Copy)');
            $copy->slug = Product::uniqueSlug($source->slug.'-copy');
            $copy->sku = null;
            $copy->is_published = false;
            $copy->priced_image_path = null;
            $copy->priced_image_layout = null;
            $copy->video_path = null;
            $copy->save();

            if ($source->tags->isNotEmpty()) {
                $copy->tags()->sync($source->tags->pluck('id')->all());
            }

            if ($source->materials->isNotEmpty()) {
                $materialSync = [];
                foreach ($source->materials as $material) {
                    $materialSync[$material->id] = [
                        'quantity' => (float) ($material->pivot->quantity ?? 1),
                        'is_primary' => (bool) ($material->pivot->is_primary ?? false),
                    ];
                }
                $copy->materials()->sync($materialSync);
            }

            foreach ($source->costHeads as $head) {
                $copy->costHeads()->create([
                    'name' => $head->name,
                    'amount' => $head->amount,
                    'sort_order' => $head->sort_order,
                ]);
            }

            return $copy;
        });
    }
}
