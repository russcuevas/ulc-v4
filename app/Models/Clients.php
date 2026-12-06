<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Clients extends Model
{
    use HasFactory;

    protected $fillable = [
        'fullname',
        'phone',
        'phone_number_2',
        'area_id',
        'from_sa',
        'gender',
        'created_by',
    ];

    protected $casts = [
        'from_sa' => 'boolean',
    ];
}