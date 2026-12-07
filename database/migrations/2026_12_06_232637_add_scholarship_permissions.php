<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'scholarships.view' => ['super-admin', 'koordinator', 'verifikator', 'pimpinan'],
        'scholarships.manage' => ['super-admin', 'koordinator'],
    ];

    /**
     * Hak akses menu Penerima beasiswa. Seeder hanya dijalankan saat pemasangan awal, sehingga peran yang
     * sudah ada di produksi menerima hak barunya melalui migrasi ini.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::GRANTS as $permission => $roles) {
            Permission::findOrCreate($permission, 'web');
            Role::where('guard_name', 'web')->whereIn('name', $roles)->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::where('guard_name', 'web')->whereIn('name', array_keys(self::GRANTS))->delete();
    }
};
