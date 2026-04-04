<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'is_active'])]
class AmenityCategory extends Model
{
    use SoftDeletes;

    protected function casts()
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
