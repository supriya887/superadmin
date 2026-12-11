<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaqCategory extends Model
{
    protected $connection = 'pgsql_product';
    protected $table = 'faq_categories';

    // Set to false since your psql table only has created_at (no updated_at)
    public $timestamps = false;

    protected $fillable = ['slug', 'name', 'display_order', 'is_active'];

    public function faqs()
    {
        return $this->hasMany(Faq::class, 'category_id');
    }
}