<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'extra' => 'array'];
    }
}
