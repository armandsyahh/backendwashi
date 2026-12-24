<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\SettingsService;
use App\Support\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    /** Grup yang memiliki logo. */
    private const LOGO_GROUPS = ['business', 'receipt'];

    public function __construct(private readonly SettingsService $settings) {}

    public function index(): JsonResponse
    {
        $all = array_map(self::present(...), $this->settings->all());

        // Penanda agar dashboard memberi label "Data Demo" selama data contoh masih dipakai.
        return response()->json(['data' => [...$all, 'demo_data' => ActivityLog::where('action', 'demo.seed')->exists()]]);
    }

    public function update(Request $request): JsonResponse
    {
        $group = $request->validate(['group' => ['required', Rule::in(SettingsService::groups())]])['group'];
        $values = $request->validate(SettingsService::rules($group));

        $updated = $this->settings->update($group, $values);
        ActivityLog::record('settings.update', "Mengubah pengaturan {$group}", properties: ['group' => $group]);

        return response()->json(['data' => self::present($updated), 'message' => 'Pengaturan disimpan.']);
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $group = $this->logoGroup($request);
        $request->validate(['image' => ImageStorage::RULES]);

        $path = ImageStorage::replace($request->file('image'), 'logos', $this->settings->get($group)['logo']);

        return $this->saveLogo($group, $path, 'Logo diperbarui.');
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        $group = $this->logoGroup($request);
        ImageStorage::delete($this->settings->get($group)['logo']);

        return $this->saveLogo($group, null, 'Logo dikembalikan ke bawaan.');
    }

    /** Mengganti path logo dengan URL. */
    public static function present(array $values): array
    {
        return array_key_exists('logo', $values) ? [...$values, 'logo' => ImageStorage::url($values['logo'])] : $values;
    }

    private function logoGroup(Request $request): string
    {
        return $request->validate(['group' => ['required', Rule::in(self::LOGO_GROUPS)]])['group'];
    }

    private function saveLogo(string $group, ?string $path, string $message): JsonResponse
    {
        $updated = $this->settings->update($group, ['logo' => $path]);
        ActivityLog::record('settings.logo', "Mengubah logo {$group}");

        return response()->json(['data' => self::present($updated), 'message' => $message]);
    }
}
