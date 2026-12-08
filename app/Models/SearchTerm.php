<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Search terms, feeding the "most searched" panel retained from v1. */
class SearchTerm extends Model
{
    protected $table = 'searches';

    protected $fillable = ['term'];
}
