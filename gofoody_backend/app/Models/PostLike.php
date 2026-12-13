<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostLike extends Model
{
    public const UPDATED_AT = null;

    // user_id do service gán từ $request->user(), không lấy từ body.
    protected $fillable = ['user_id'];
}
