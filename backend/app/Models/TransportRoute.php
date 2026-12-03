<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class TransportRoute extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'route_name', 'vehicle_no', 'driver_name', 'driver_phone', 'monthly_fee_pkr'];
}
