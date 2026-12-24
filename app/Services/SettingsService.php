<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Pengaturan disimpan per grup sebagai JSON. Nilai yang belum pernah diubah memakai default di bawah,
 * sehingga menambah pengaturan baru cukup menambah satu baris default + satu aturan validasi.
 */
class SettingsService
{
    private const DAYS = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];

    private const DEFAULTS = [
        'business' => [
            'name' => 'WASHiWASHi Motor Wash',
            'tagline' => 'Bersih Hari Ini, Nyaman Setiap Saat',
            'address' => 'Jl. Nginden Semolo No 100D, Surabaya',
            'phone' => '',
            'whatsapp' => '',
            'email' => '',
            'instagram' => '',
            'tiktok' => '',
            'website' => 'www.washiwashi.id',
            'logo' => null,
        ],
        'operational' => [
            // Kosong = jam belum diisi admin; website tidak menampilkan jam karangan.
            'hours' => [],
            'location_info' => '',
            'maps_embed_url' => '',
        ],
        'receipt' => [
            'name' => 'WASHi WASHi',
            'subtitle' => 'MOTO WASH - SURABAYA',
            'address' => 'Jl. Nginden Semolo No 100D',
            'phone' => '',
            'contact' => 'www.washiwashi.id',
            'footer' => "Jangan Lupa\nBarang Bawaan Anda\nTerima Kasih",
            'paper_width' => 58,
            'auto_print' => true,
            'logo' => null,
        ],
        'website' => [
            'hero_label' => 'Cuci Motor Modern & Terjangkau',
            'hero_title' => 'WASHiWASHi Motor Wash',
            'hero_subtitle' => 'Bersih Maksimal, Perjalanan Lebih Nyaman!',
            'hero_description' => 'Nikmati pengalaman cuci motor yang bersih, cepat, profesional, dan terjangkau.',
            'about_title' => 'Lebih dari Sekadar Cuci Motor',
            'about_description' => 'WASHiWASHi hadir untuk memberikan layanan cuci motor terbaik dengan kualitas pencucian profesional, harga terjangkau, dan pelayanan ramah untuk semua pelanggan.',
            'services_title' => 'Layanan Cuci Motor Kami',
            'services_description' => 'Pilih layanan sesuai ukuran motor Anda. Harga jelas sejak awal, tanpa biaya tambahan.',
            'contact_title' => 'Siap Membuat Motor Anda Bersih Kembali?',
            'contact_description' => 'Hubungi kami untuk bertanya soal layanan atau antrean hari ini.',
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return array_map(fn (string $group) => $this->get($group), array_combine(array_keys(self::DEFAULTS), array_keys(self::DEFAULTS)));
    }

    /** @return array<string, mixed> */
    public function get(string $group): array
    {
        $stored = DB::table($this->table($group))->where('key', $group)->value('value');

        return [...self::DEFAULTS[$group], ...($stored ? json_decode($stored, true) : [])];
    }

    /** Hanya kunci yang dikenal yang disimpan. */
    public function update(string $group, array $values): array
    {
        $merged = [...$this->get($group), ...array_intersect_key($values, self::DEFAULTS[$group])];

        // ConvertEmptyStringsToNull mengubah "" menjadi null; kembalikan ke tipe default.
        foreach (self::DEFAULTS[$group] as $key => $default) {
            if ($merged[$key] === null && is_string($default)) {
                $merged[$key] = '';
            }
        }

        DB::table($this->table($group))->updateOrInsert(['key' => $group], ['value' => json_encode($merged), 'updated_at' => now()]);

        return $merged;
    }

    public static function groups(): array
    {
        return array_keys(self::DEFAULTS);
    }

    public static function rules(string $group): array
    {
        return match ($group) {
            'business' => [
                'name' => ['required', 'string', 'max:100'],
                'tagline' => ['nullable', 'string', 'max:150'],
                'address' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:25'],
                'whatsapp' => ['nullable', 'regex:/^(\+?62|0)8[0-9]{7,12}$/'],
                'email' => ['nullable', 'email', 'max:150'],
                'instagram' => ['nullable', 'regex:/^@?[A-Za-z0-9._]{1,30}$/'],
                'tiktok' => ['nullable', 'regex:/^@?[A-Za-z0-9._]{1,30}$/'],
                'website' => ['nullable', 'string', 'max:150'],
            ],
            'operational' => [
                'hours' => ['present', 'array', 'max:7'],
                'hours.*.day' => ['required', 'distinct', 'in:'.implode(',', self::DAYS)],
                'hours.*.is_open' => ['required', 'boolean'],
                'hours.*.open' => ['required', 'date_format:H:i'],
                'hours.*.close' => ['required', 'date_format:H:i'],
                'location_info' => ['nullable', 'string', 'max:500'],
                'maps_embed_url' => ['nullable', 'url', 'starts_with:https://www.google.com/maps/embed', 'max:1000'],
            ],
            'receipt' => [
                'name' => ['required', 'string', 'max:50'],
                'subtitle' => ['nullable', 'string', 'max:50'],
                'address' => ['nullable', 'string', 'max:150'],
                'phone' => ['nullable', 'string', 'max:25'],
                'contact' => ['nullable', 'string', 'max:50'],
                'footer' => ['nullable', 'string', 'max:200'],
                'paper_width' => ['required', 'integer', 'in:58,80'],
                'auto_print' => ['required', 'boolean'],
            ],
            'website' => [
                'hero_label' => ['nullable', 'string', 'max:60'],
                'hero_title' => ['required', 'string', 'max:80'],
                'hero_subtitle' => ['nullable', 'string', 'max:120'],
                'hero_description' => ['nullable', 'string', 'max:300'],
                'about_title' => ['required', 'string', 'max:100'],
                'about_description' => ['nullable', 'string', 'max:1500'],
                'services_title' => ['required', 'string', 'max:100'],
                'services_description' => ['nullable', 'string', 'max:300'],
                'contact_title' => ['required', 'string', 'max:100'],
                'contact_description' => ['nullable', 'string', 'max:300'],
            ],
        };
    }

    private function table(string $group): string
    {
        return $group === 'website' ? 'website_settings' : 'business_settings';
    }
}
