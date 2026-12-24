<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Data wajib untuk menjalankan aplikasi (aman untuk produksi & aman dijalankan ulang). */
class DatabaseSeeder extends Seeder
{
    private const PERMISSIONS = [
        'dashboard.view' => 'Melihat dashboard',
        'transactions.create' => 'Membuat transaksi',
        'transactions.view' => 'Melihat transaksi sendiri',
        'transactions.view_all' => 'Melihat transaksi semua kasir',
        'transactions.confirm' => 'Mengonfirmasi pembayaran',
        'transactions.cancel' => 'Membatalkan transaksi lunas',
        'customers.view' => 'Melihat pelanggan',
        'customers.manage' => 'Mengelola pelanggan',
        'services.manage' => 'Mengelola layanan & harga',
        'employees.manage' => 'Mengelola karyawan',
        'reports.view' => 'Melihat laporan',
        'purchase_orders.manage' => 'Mengelola Purchase Order',
        'settings.manage' => 'Mengelola pengaturan',
    ];

    private const CASHIER_PERMISSIONS = ['dashboard.view', 'transactions.create', 'transactions.view', 'transactions.confirm'];

    public function run(): void
    {
        $ids = collect(self::PERMISSIONS)->map(fn (string $label, string $name) => Permission::updateOrCreate(['name' => $name], ['label' => $label])->id);
        $admin = Role::updateOrCreate(['name' => Role::ADMIN], ['label' => 'Admin']);
        $cashier = Role::updateOrCreate(['name' => Role::CASHIER], ['label' => 'Kasir']);
        $admin->permissions()->sync($ids->values());
        $cashier->permissions()->sync($ids->only(self::CASHIER_PERMISSIONS)->values());

        foreach ([[PaymentMethod::CASH, 'Tunai', false], [PaymentMethod::QRIS, 'QRIS', true], [PaymentMethod::TRANSFER, 'Transfer', true]] as [$code, $name, $confirm]) {
            PaymentMethod::updateOrCreate(['code' => $code], ['name' => $name, 'requires_confirmation' => $confirm]);
        }

        // Harga awal hanya dibuat sekali; perubahan admin tidak pernah ditimpa.
        if (Service::withTrashed()->doesntExist()) {
            foreach ([
                ['Cuci Motor Kecil', 15000, 'Untuk motor bebek dan skutik kecil. Bodi, velg, dan kolong dibersihkan lalu dikeringkan.'],
                ['Cuci Motor Sedang', 20000, 'Untuk skutik besar dan motor sport ringan dengan bodi yang lebih lebar.'],
                ['Cuci Motor Besar', 25000, 'Untuk motor sport dan motor besar, termasuk area mesin dan celah bodi.'],
                ['Cuci + Wax', 35000, 'Cuci menyeluruh ditambah lapisan wax agar bodi motor tampak lebih mengilap.'],
            ] as $i => [$name, $price, $description]) {
                Service::create(['name' => $name, 'price' => $price, 'description' => $description, 'sort_order' => $i + 1]);
            }
        }

        $this->createAdmin($admin);
    }

    private function createAdmin(Role $role): void
    {
        if (User::where('role_id', $role->id)->exists()) {
            return;
        }

        $email = config('washiwashi.admin_email');
        $password = config('washiwashi.admin_password') ?: Str::password(14, symbols: false);
        $user = User::create(['name' => 'Admin', 'email' => $email, 'password' => $password, 'role_id' => $role->id]);
        $user->employee()->create(['position' => 'Pemilik']);

        $this->command?->warn("Akun admin dibuat -> email: {$email} | password: {$password}");
        $this->command?->warn('Catat password ini, lalu ganti melalui menu Profile.');
    }
}
