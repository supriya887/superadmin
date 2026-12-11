<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{

protected $connection = 'pgsql_product';
    protected $table = 'faqs';

    protected $fillable = [
        'category_id',
        'audiences',
        'question',
        'answer',
        'metadata',
        'display_order',
        'is_active',
    ];

    // Hide the internal PostgreSQL tsvector column from JSON API responses
    protected $hidden = ['search_vector'];

    protected $casts = [
        'metadata'  => 'array',
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(FaqCategory::class, 'category_id');
    }

    // Filter by PostgreSQL TEXT[] audience ('partner', 'b2c', 'all')
    public function scopeForAudience($query, string $audience = 'all')
    {
        return $query->whereRaw(
            "(audiences @> ARRAY[?]::TEXT[] OR audiences @> ARRAY['all']::TEXT[])",
            [$audience]
        );
    }
}