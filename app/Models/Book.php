<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $fillable = [
        'external_id',
        'title',
        'author_name',
        'first_publish_year',
        'synced_at',
    ];

    protected $casts = [
        'synced_at' => 'datetime',
    ];
}