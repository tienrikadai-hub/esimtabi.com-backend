<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;


use Illuminate\Support\Facades\File;
use App\Models\Country;
use PragmaRX\Countries\Package\Countries;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Run collaborator level seeder first
        $this->call(CollaboratorLevelSeeder::class);
        
        // Create permissions for courses
        $coursePermissions = [
            ['name' => 'view-debt', 'description' => 'Quyền xem hồ sơ nợ'],
            ['name' => 'create-debt', 'description' => 'Quyền tạo hồ sơ nợ mới'],
            ['name' => 'edit-debt', 'description' => 'Quyền chỉnh sửa hồ sơ nợ hiện có'],
            ['name' => 'delete-debt', 'description' => 'Quyền xóa hồ sơ nợ']
        ];

        foreach ($coursePermissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => $permission['name'],
                'guard_name' => 'web',
                'description' => $permission['description']
            ]);
        }


        // Create permissions for account
        $accountPermissions = [
            ['name' => 'view-user', 'description' => 'Quyền xem thông tin tài khoản'],
            ['name' => 'create-user', 'description' => 'Quyền tạo tài khoản mới'],
            ['name' => 'edit-user', 'description' => 'Quyền chỉnh sửa thông tin tài khoản'],
            ['name' => 'delete-user', 'description' => 'Quyền xóa tài khoản']
        ];

        foreach ($accountPermissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => $permission['name'],
                'guard_name' => 'web',
                'description' => $permission['description']
            ]);
        }

        // Create permissions for questions
        $questionPermissions = [
            ['name' => 'view-agency', 'description' => 'Quyền xem hồ sơ đại lý'],
            ['name' => 'create-agency', 'description' => 'Quyền tạo hồ sơ đại lý mới'],
            ['name' => 'edit-agency', 'description' => 'Quyền chỉnh sửa hồ sơ đại lý hiện có'],
            ['name' => 'delete-agency', 'description' => 'Quyền xóa hồ sơ đại lý'],
            ['name' => 'view-machine', 'description' => 'Quyền xem hồ sơ máy'],
            ['name' => 'create-machine', 'description' => 'Quyền tạo hồ sơ máy mới'],
            ['name' => 'edit-machine', 'description' => 'Quyền chỉnh sửa hồ sơ máy hiện có'],
            ['name' => 'delete-machine', 'description' => 'Quyền xóa hồ sơ máy'],
            ['name' => 'view-bank', 'description' => 'Quyền xem hồ sơ ngân hàng'],
            ['name' => 'create-bank', 'description' => 'Quyền tạo hồ sơ ngân hàng mới'],
            ['name' => 'edit-bank', 'description' => 'Quyền chỉnh sửa hồ sơ ngân hàng hiện có'],
            ['name' => 'delete-bank', 'description' => 'Quyền xóa hồ sơ ngân hàng'],
            ['name' => 'view-system', 'description' => 'Quyền xem hệ thống']
        ];

        foreach ($questionPermissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => $permission['name'],
                'guard_name' => 'web',
                'description' => $permission['description']
            ]);
        }

        // Create permissions for lessons
        $lessonPermissions = [
            ['name' => 'view-group', 'description' => 'Quyền xem hồ sơ nhóm'],
            ['name' => 'create-group', 'description' => 'Quyền tạo hồ sơ nhóm mới'],
            ['name' => 'edit-group', 'description' => 'Quyền chỉnh sửa hồ sơ nhóm hiện có'],
            ['name' => 'delete-group', 'description' => 'Quyền xóa hồ sơ nhóm']
        ];

        foreach ($lessonPermissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => $permission['name'],
                'guard_name' => 'web',
                'description' => $permission['description']
            ]);
        }

        // Create super admin role
        $superAdminRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        try {
            $superAdminRole->syncPermissions(Permission::all());
        } catch (\Throwable $th) {
            //throw $th;
        }

        // check if super admin user exists
        $existingSuperAdmin = \App\Models\User::where('email', 'superadmin@gmail.com')->first();
        if (!$existingSuperAdmin) {
            $superAdmin = \App\Models\User::create([
                'name' => 'Super Admin',
                'email' => 'superadmin@gmail.com',
                'password' => bcrypt('123456789'),
                'avatar' => 'https://png.pngtree.com/png-vector/20220709/ourmid/pngtree-businessman-user-avatar-wearing-suit-with-red-tie-png-image_5809521.png'
            ]);

            // Assign super admin role to user
            $superAdmin->assignRole($superAdminRole);
        }
        // Sync all permissions to super-admin role again to ensure they have all permissions
        $superAdminRole = \Spatie\Permission\Models\Role::where('name', 'super-admin')->first();
        $allPermissions = \Spatie\Permission\Models\Permission::all();
        $superAdminRole->givePermissionTo($allPermissions);

        // Create agency role
        $userRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        // Get debt related permissions
        $debtPermissions = \Spatie\Permission\Models\Permission::where('name', 'like', '%-debt')->get();

        // dd($debtPermissions);
        // Assign debt permissions to agency role
        $userRole->syncPermissions($debtPermissions);

        // Create agency user if not exists
        $existingAgency = \App\Models\User::where('email', 'agency@gmail.com')->first();
        if (!$existingAgency) {
            $agency = \App\Models\User::create([
                'name' => 'Người dùng',
                'email' => 'user@gmail.com',
                'password' => bcrypt('123456789'),
                'avatar' => 'https://png.pngtree.com/png-vector/20220709/ourmid/pngtree-businessman-user-avatar-wearing-suit-with-red-tie-png-image_5809521.png'
            ]);

            // Assign agency role to user
            $agency->assignRole($userRole);
        }

        $json = File::get(database_path('seeders/data/countries.json'));
        $countries = json_decode($json, true);

        foreach ($countries as $country) {
            // Thay thế dòng này
            $translatedName = translate_name($country['name']);

            Country::create([
                'main_name' => $translatedName ?? '',
                'name' =>  $country['name'],
                'cca2' => $country['cca2'] ?? '',
                'cca3' => $country['cca3'] ?? '',
                'region' => $country['region'] ?? null,
                'subregion' => $country['subregion'] ?? null,
                'emoji' => $country['emoji'] ?? null,
                'flag_url' => $country['flag_url'] ?? null,
                'slug' => 'esim-' . \Illuminate\Support\Str::slug($translatedName ?? ''),
            ]);
        }
    }
}
