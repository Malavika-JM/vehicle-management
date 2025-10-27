<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    protected $table = 'staff'; // Ensures Laravel uses the correct table
    // Protect no fields — all are mass assignable
    protected $guarded = [];

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class, 'staff_id');
    }
}
