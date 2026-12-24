<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GalleryImage extends Model
{
    public const CATEGORIES = ['tempat', 'area', 'proses', 'peralatan', 'hasil'];

    protected $fillable = ['path', 'caption', 'category'];
}
