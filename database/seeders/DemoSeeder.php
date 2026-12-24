<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data CONTOH untuk pengembangan. Tidak dipanggil DatabaseSeeder dan menolak berjalan di produksi.
 * Hapus semua data contoh dengan: php artisan migrate:fresh --seed
 */
class DemoSeeder extends Seeder
{
    private const DAYS = 75;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di produksi.');
        }

        if (Transaction::exists()) {
            throw new RuntimeException('Tabel transaksi sudah berisi data; DemoSeeder dibatalkan agar data asli tidak tercampur.');
        }

        mt_srand(20260101);

        DB::transaction(function () {
            $cashiers = $this->cashiers();
            $customers = $this->customers();
            $this->transactions($cashiers, $customers);
            $this->purchaseOrders();
            ActivityLog::record('demo.seed', 'Data demo dibuat');
        });
    }

    /** @return list<User> */
    private function cashiers(): array
    {
        $roleId = Role::where('name', Role::CASHIER)->value('id');
        $password = config('washiwashi.demo_password') ?: Str::password(12, symbols: false);

        $users = collect([['Dimas Pratama', 'dimas'], ['Siti Rahma', 'siti']])->map(function (array $row) use ($roleId, $password) {
            $user = User::create(['name' => $row[0], 'email' => "{$row[1]}@demo.washiwashi.id", 'password' => $password, 'role_id' => $roleId]);
            $user->employee()->create(['position' => 'Kasir', 'phone' => '0800-0000-000'.$user->id, 'joined_at' => today()->subMonths(5)]);

            return $user;
        })->all();

        $this->command?->warn("Akun kasir demo -> dimas@demo.washiwashi.id / siti@demo.washiwashi.id | password: {$password}");

        return $users;
    }

    /** @return list<Customer> */
    private function customers(): array
    {
        $names = ['Budi Santoso', 'Rina Wulandari', 'Agus Setiawan', 'Dewi Lestari', 'Fajar Nugroho', 'Intan Permata', 'Yoga Saputra', 'Maya Anggraini', 'Hendra Wijaya', 'Putri Amelia', 'Rizky Maulana', 'Lina Marlina', 'Bayu Aditya', 'Nadia Safitri', 'Eko Prasetyo', 'Wahyu Hidayat'];

        return array_map(fn (string $name, int $i) => Customer::create([
            'name' => $name,
            'phone' => sprintf('0800-1000-%04d', $i + 1),
            'plate_number' => $this->plate(),
        ]), $names, array_keys($names));
    }

    private function transactions(array $cashiers, array $customers): void
    {
        $services = Service::orderBy('sort_order')->get()->all();
        $methods = PaymentMethod::all()->keyBy('code');
        $now = CarbonImmutable::now();

        for ($d = self::DAYS; $d >= 0; $d--) {
            $day = $now->subDays($d)->startOfDay();
            $count = mt_rand(9, 16) + ($day->isWeekend() ? mt_rand(6, 11) : 0) + intdiv(self::DAYS - $d, 15);
            $times = [];

            for ($i = 0; $i < $count; $i++) {
                $times[] = $day->addMinutes(mt_rand(8 * 60, 20 * 60 + 30));
            }

            sort($times);
            // Hari ini: jangan membuat transaksi di masa depan.
            $times = array_values(array_filter($times, fn ($t) => $t->lt($now)));

            foreach ($times as $n => $time) {
                $this->transaction($n + 1, $time, $cashiers[mt_rand(0, 1)], $customers, $services, $methods, $d === 0 && $n >= count($times) - 1);
            }

            DB::table('invoice_counters')->insert(['date' => $day->toDateString(), 'last_number' => count($times)]);
        }
    }

    private function transaction(int $number, CarbonImmutable $time, User $cashier, array $customers, array $services, $methods, bool $latest): void
    {
        $service = $services[$this->weighted([34, 38, 14, 14])];
        $quantity = mt_rand(1, 100) > 94 ? 2 : 1;
        $total = $service->price * $quantity;
        $method = $methods[[PaymentMethod::CASH, PaymentMethod::QRIS, PaymentMethod::TRANSFER][$latest ? 1 : $this->weighted([52, 36, 12])]];
        $isCash = $method->code === PaymentMethod::CASH;
        $status = match (true) {
            $latest => Transaction::STATUS_PENDING,
            mt_rand(1, 100) > 97 => Transaction::STATUS_CANCELLED,
            default => Transaction::STATUS_PAID,
        };
        $customer = mt_rand(1, 100) > 65 ? $customers[mt_rand(0, count($customers) - 1)] : null;
        $cash = $isCash ? (int) (ceil($total / 50000) * 50000) : null;
        $paidAt = $status === Transaction::STATUS_PENDING ? null : $time;

        $transaction = new Transaction([
            'invoice_number' => sprintf('INV-%s-%04d', $time->format('Ymd'), $number),
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => str_repeat('0', 64),
            'cashier_id' => $cashier->id,
            'customer_id' => $customer?->id,
            'payment_method_id' => $method->id,
            'plate_number' => $customer?->plate_number ?? (mt_rand(1, 100) > 12 ? $this->plate() : null),
            'subtotal' => $total,
            'total' => $total,
            'cash_received' => $cash,
            'change_amount' => $isCash ? $cash - $total : 0,
            'status' => $status,
            'paid_at' => $paidAt,
            'cancelled_at' => $status === Transaction::STATUS_CANCELLED ? $time->addMinutes(5) : null,
            'cancelled_by' => $status === Transaction::STATUS_CANCELLED ? User::value('id') : null,
            'cancel_reason' => $status === Transaction::STATUS_CANCELLED ? 'Salah memilih layanan' : null,
        ]);
        $transaction->created_at = $time;
        $transaction->updated_at = $time;
        $transaction->save();

        $transaction->items()->create(['service_id' => $service->id, 'service_name' => $service->name, 'unit_price' => $service->price, 'quantity' => $quantity, 'subtotal' => $total]);
        $transaction->payment()->create([
            'payment_method_id' => $method->id,
            'amount' => $total,
            'status' => ['pending' => 'pending', 'paid' => 'confirmed', 'cancelled' => 'cancelled'][$status],
            'confirmed_by' => $paidAt ? $cashier->id : null,
            'confirmed_at' => $paidAt,
        ]);
    }

    private function purchaseOrders(): void
    {
        $rows = [
            // [supplier, tanggal PO (hari lalu), jatuh tempo (hari dari sekarang), selesai, barang]
            ['Sumber Bersih Supplier', 20, -3, false, [['Shampo motor 5L', 6, 85000], ['Semir ban 1L', 10, 32000]]],
            ['Toko Jaya Teknik', 9, 4, false, [['Selang high pressure 10m', 2, 275000], ['Nozzle semprot', 3, 68000]]],
            ['Mitra Microfiber', 5, 7, false, [['Lap microfiber 40x40', 60, 9500]]],
            ['Sumber Bersih Supplier', 2, 24, false, [['Wax body 500ml', 12, 74000]]],
            ['Toko Jaya Teknik', 48, -18, true, [['Servis kompresor', 1, 450000]]],
        ];

        foreach ($rows as $i => [$supplier, $ago, $due, $done, $items]) {
            $lines = array_map(fn (array $l) => ['name' => $l[0], 'quantity' => $l[1], 'unit_price' => $l[2], 'subtotal' => $l[1] * $l[2]], $items);
            $date = today()->subDays($ago);

            $po = PurchaseOrder::create([
                'po_number' => sprintf('PO-%s-%03d', $date->format('Ym'), $i + 1),
                'supplier_id' => Supplier::firstOrCreate(['name' => $supplier])->id,
                'order_date' => $date,
                'due_date' => today()->addDays($due),
                'description' => 'Kebutuhan operasional cuci motor',
                'total' => array_sum(array_column($lines, 'subtotal')),
                'completed_at' => $done ? now()->subDays(20) : null,
            ]);
            $po->items()->createMany($lines);
        }
    }

    private function plate(): string
    {
        $letters = 'ABCDEFGHJKLMNPRSTUVWXYZ';
        $region = ['L', 'L', 'L', 'W', 'W', 'N', 'M', 'AG'][mt_rand(0, 7)];

        return "{$region} ".mt_rand(1000, 9999).' '.$letters[mt_rand(0, 22)].$letters[mt_rand(0, 22)];
    }

    /** @param list<int> $weights */
    private function weighted(array $weights): int
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $index => $weight) {
            if (($roll -= $weight) <= 0) {
                return $index;
            }
        }

        return 0;
    }
}
