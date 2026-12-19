<?php

namespace Database\Seeders;

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Seeder;

class PermissionsSeeder extends Seeder
{
    public function run(PermissionSynchronizer $sync): void
    {
        $sync->sync();
    }
}
