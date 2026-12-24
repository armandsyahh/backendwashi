<?php

namespace Tests\Feature;

use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->admin());
    }

    private function po(int $dueInDays): array
    {
        return [
            'supplier_name' => 'Sumber Bersih',
            'order_date' => today()->subDays(30)->toDateString(),
            'due_date' => today()->addDays($dueInDays)->toDateString(),
            'items' => [['name' => 'Shampo', 'quantity' => 3, 'unit_price' => 50000]],
        ];
    }

    public function test_po_status_uses_due_date(): void
    {
        foreach ([8 => 'upcoming', 7 => 'warning', 0 => 'warning', -1 => 'overdue'] as $days => $status) {
            $this->postJson('/api/purchase-orders', $this->po($days))->assertCreated()
                ->assertJsonPath('data.status', $status)->assertJsonPath('data.days_left', $days)->assertJsonPath('data.total', 150000);
        }

        // 3 PO bermasalah = 3 notifikasi, dan tidak bertambah saat dibuka ulang.
        $this->getJson('/api/notifications')->assertJsonPath('data.unread', 3);
        $this->getJson('/api/notifications')->assertJsonPath('data.unread', 3);

        $id = $this->getJson('/api/purchase-orders')->json('data.0.id');
        $this->putJson("/api/purchase-orders/{$id}/status", ['completed' => true])->assertJsonPath('data.status', 'completed');
        $this->getJson('/api/notifications')->assertJsonPath('data.unread', 2);
    }

    public function test_po_is_not_counted_as_revenue(): void
    {
        $po = [...$this->po(3), 'order_date' => today()->toDateString()];
        $this->postJson('/api/purchase-orders', $po)->assertCreated();
        $this->getJson('/api/reports/daily')->assertJsonPath('data.summary.revenue', 0)->assertJsonPath('data.purchases.total', 150000);
        $this->postJson('/api/purchase-orders', [...$po, 'due_date' => today()->subDay()->toDateString()])->assertStatus(422);
    }

    public function test_reports_compare_equal_periods(): void
    {
        $this->travelTo('2026-03-18 12:00:00'); // Rabu
        $this->loginAs($this->admin());
        $sale = function (string $at) {
            $id = $this->postJson('/api/transactions', $this->salePayload())->json('data.id');
            Transaction::whereKey($id)->update(['paid_at' => $at]);
        };
        $sale('2026-03-18 09:00:00');
        $sale('2026-03-16 23:59:59');
        $sale('2026-03-11 09:00:00');
        $sale('2026-03-14 09:00:00'); // Sabtu lalu: di luar pembanding karena minggu ini baru sampai Rabu.

        $week = $this->getJson('/api/reports/weekly')->assertOk()->json('data');
        $this->assertSame(['2026-03-16', '2026-03-22'], [$week['period']['start'], $week['period']['end']]);
        $this->assertSame(60000, $week['summary']['revenue']);
        $this->assertSame(30000, $week['comparison']['revenue']);
        $this->assertEquals(100, $week['comparison']['revenue_change']);
        $this->assertCount(3, $week['series']);

        $month = $this->getJson('/api/reports/monthly?month=2026-03')->json('data');
        $this->assertSame(120000, $month['summary']['revenue']);
        $this->assertSame(['2026-02-01', '2026-02-18'], [$month['comparison']['start'], $month['comparison']['end']]);
        $this->assertCount(6, $month['growth']);
        $this->getJson('/api/reports/range?start=2026-03-10&end=2026-03-15')->assertJsonPath('data.summary.revenue', 60000);
        $this->getJson('/api/dashboard/revenue?period=weekly')->assertOk()->assertJsonCount(12, 'data.series');
    }

    public function test_employee_crud_and_reset_password(): void
    {
        $data = ['name' => 'Sari', 'email' => 'sari@test.id', 'role' => 'kasir', 'phone' => '0812', 'position' => 'Kasir'];
        $this->postJson('/api/employees', [...$data, 'password' => 'pendek'])->assertStatus(422);
        $id = $this->postJson('/api/employees', [...$data, 'password' => 'rahasia123'])->assertCreated()->json('data.id');
        $this->putJson("/api/employees/{$id}", [...$data, 'name' => 'Sari Dewi'])->assertJsonPath('data.name', 'Sari Dewi');
        $this->putJson("/api/employees/{$id}/password", ['password' => 'gantibaru1'])->assertOk();
        $this->postJson('/api/auth/login', ['email' => 'sari@test.id', 'password' => 'gantibaru1'])->assertOk();
        $this->getJson("/api/employees/{$id}/activities")->assertJsonPath('data.0.action', 'auth.login');
    }

    public function test_customer_plate_is_normalized_and_unique(): void
    {
        $this->postJson('/api/customers', ['name' => 'Ani', 'plate_number' => 'w 55 xy'])->assertCreated()->assertJsonPath('data.plate_number', 'W 55 XY');
        $this->postJson('/api/customers', ['name' => 'Ina', 'plate_number' => 'W55XY'])->assertStatus(422);
        $id = $this->getJson('/api/customers')->json('data.0.id');
        $this->deleteJson("/api/customers/{$id}")->assertOk();
        $this->postJson('/api/customers', ['name' => 'Ina', 'plate_number' => 'W55XY'])->assertCreated();
    }

    public function test_settings_sync_to_public_and_validate(): void
    {
        $this->putJson('/api/settings', ['group' => 'business', 'name' => 'WASHi', 'whatsapp' => 'abc'])->assertStatus(422);
        $this->putJson('/api/settings', ['group' => 'business', 'name' => 'WASHi', 'whatsapp' => '081234567890', 'logo' => '../x'])->assertOk()->assertJsonPath('data.logo', null);
        $this->putJson('/api/settings', ['group' => 'operational', 'hours' => [], 'maps_embed_url' => 'https://evil.test/'])->assertStatus(422);
        $this->putJson('/api/settings', ['group' => 'website', 'hero_title' => 'Halo', 'about_title' => 'A', 'services_title' => 'S', 'contact_title' => 'C', 'hero_label' => ''])->assertOk()->assertJsonPath('data.hero_label', '');
        $this->getJson('/api/public/site')->assertJsonPath('data.business.whatsapp', '081234567890')->assertJsonPath('data.website.hero_title', 'Halo');
    }

    public function test_uploads_accept_images_only(): void
    {
        Storage::fake('public');
        $this->post('/api/gallery', ['image' => UploadedFile::fake()->create('x.php', 5), 'category' => 'proses'], ['Accept' => 'application/json'])->assertStatus(422);
        $res = $this->post('/api/gallery', ['image' => UploadedFile::fake()->image('a.jpg'), 'category' => 'proses'])->assertCreated();
        $path = str_replace('/storage/', '', $res->json('data.url'));
        Storage::disk('public')->assertExists($path);
        $this->deleteJson('/api/gallery/'.$res->json('data.id'))->assertOk();
        Storage::disk('public')->assertMissing($path);
        $this->post('/api/settings/logo', ['group' => 'receipt', 'image' => UploadedFile::fake()->image('l.png')])->assertOk();
        $this->assertNotNull($this->getJson('/api/settings')->json('data.receipt.logo'));
        $this->post('/api/services/1/image', ['image' => UploadedFile::fake()->image('s.webp')])->assertOk();
    }
}
