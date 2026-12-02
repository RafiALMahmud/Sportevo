<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountNotification extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['payload' => 'encrypted:array', 'read_at' => 'datetime'];
}
