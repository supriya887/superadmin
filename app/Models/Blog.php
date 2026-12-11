<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Blog extends Model
{
    protected $connection = 'pgsql_product';
    protected $table = 'blogs';

    protected $fillable = [
        'title',
        'slug',
        'category',
        'author_name',
        'featured_image',
        'short_description',
        'content',
        'meta_title',
        'meta_description',
        'status',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];
}