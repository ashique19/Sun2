<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryTagReply extends Model
{
    protected $fillable = [
        'category_id',
        'product_tag_id',
        'ai_reply_notes',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(ProductTag::class, 'product_tag_id');
    }
}
