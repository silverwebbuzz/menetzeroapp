<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Admin;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    private const EMAIL = 'menetzero@gmail.com';

    /** Local and test installs only; never used on production. */
    private const LOCAL_PASSWORD = 'admin@123456';

    /**
     * Creates the super admin if it is missing, and never touches one that
     * exists. This used updateOrCreate, so any run -- on production too --
     * reset the live super-admin password to the one printed in this file.
     *
     * On production a new admin's password must come from ADMIN_SEED_PASSWORD
     * on the command line (getenv, because production caches its config).
     */
    public function run(): void
    {
        if (Admin::where('email', self::EMAIL)->exists()) {
            $this->command?->info('Admin ' . self::EMAIL . ' already exists — left unchanged.');

            return;
        }

        $password = self::LOCAL_PASSWORD;
        if (app()->environment('production')) {
            $password = (string) getenv('ADMIN_SEED_PASSWORD');
            if (strlen($password) < 12) {
                $this->command?->error('On production, set ADMIN_SEED_PASSWORD (12+ characters): ADMIN_SEED_PASSWORD=... php artisan db:seed --class=AdminSeeder --force');

                return;
            }
        }

        Admin::create([
            'name' => 'Bhavik Koradiya',
            'email' => self::EMAIL,
            'password' => Hash::make($password),
            'is_active' => true,
        ]);

        $this->command?->info('Admin ' . self::EMAIL . ' created.');
        if (!app()->environment('production')) {
            $this->command?->info('Password: ' . self::LOCAL_PASSWORD);
        }
    }
}
