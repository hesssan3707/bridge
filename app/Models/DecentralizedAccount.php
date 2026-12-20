<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DecentralizedAccount extends Model
{
    protected $fillable = ['user_id', 'provider', 'account_reference'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
