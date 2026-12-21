<?php

namespace App\Http\Controllers;

use App\Models\WhatsappGroup;
use App\Models\WhatsappLog;
use App\Models\WhatsappRoute;
use App\Models\WhatsappSetting;
use App\Services\WhatsappService;
use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class WhatsappController extends Controller
{
    /**
     * Daftar URL gateway yang diizinkan berdasarkan IP terdaftar dan konfigurasi .env.
     *
     * @return array<int, string>
     */
    private function allowedGatewayUrls(): array
    {
        $configured = rtrim((string) config('whatsapp.url', 'http://localhost:50521'), '/');
        $host = trim((string) config('whatsapp.registered_host', '127.0.0.1'));

        $urls = array_filter([
            $configured,
            $host !== '' ? "http://{$host}:3001" : null,
            $host !== '' ? "http://{$host}:50521" : null,
            'http://localhost:3001',
            'http://localhost:50521',
        ]);

        return array_values(array_unique(array_map(fn ($u) => rtrim($u, '/'), $urls)));
    }

    /**
     * Validasi URL gateway agar hanya menghubungi host/port yang terdaftar.
     */
    private function resolveGatewayUrl(?string $requestedUrl): string
    {
        $allowed = $this->allowedGatewayUrls();
        $default = $allowed[0] ?? 'http://localhost:50521';

        if (!$requestedUrl) {
            return $default;
        }

        $normalized = rtrim(trim($requestedUrl), '/');

        return in_array($normalized, $allowed, true) ? $normalized : $default;
    }

    // 1. Tampilkan Halaman Daftar Grup, Routing Event, Mode, & Log Pesan
    public function index(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        WhatsappRoute::ensureDefaultsForFactory($factoryCode);

        $groups = WhatsappGroup::where('factory_code', $factoryCode)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
        $routes = WhatsappRoute::with('groups')
            ->where('factory_code', $factoryCode)
            ->orderBy('id')
            ->get();
        $setting = WhatsappSetting::current($factoryCode)->load('testGroup');

        $logStatus = $request->query('status');
        $logSearch = trim((string) $request->query('search', ''));

        $logsQuery = WhatsappLog::where('factory_code', $factoryCode);
        if (in_array($logStatus, ['sent', 'failed', 'skipped'], true)) {
            $logsQuery->where('status', $logStatus);
        } else {
            $logStatus = null;
        }
        if ($logSearch !== '') {
            $logsQuery->where(function ($q) use ($logSearch) {
                $q->where('event_key', 'like', "%{$logSearch}%")
                    ->orWhere('group_name', 'like', "%{$logSearch}%")
                    ->orWhere('target_group', 'like', "%{$logSearch}%")
                    ->orWhere('message', 'like', "%{$logSearch}%")
                    ->orWhere('error_message', 'like', "%{$logSearch}%");
            });
        }
        $logs = $logsQuery->latest()->paginate(15)->withQueryString();

        $rawCounts = WhatsappLog::where('factory_code', $factoryCode)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $logStats = [
            'total' => (int) $rawCounts->sum(),
            'sent' => (int) ($rawCounts['sent'] ?? 0),
            'failed' => (int) ($rawCounts['failed'] ?? 0),
            'skipped' => (int) ($rawCounts['skipped'] ?? 0),
        ];

        $gatewayPresets = $this->allowedGatewayUrls();
        $defaultGatewayUrl = $gatewayPresets[0] ?? 'http://localhost:50521';
        $registeredHost = config('whatsapp.registered_host', '127.0.0.1');

        return view('whatsapp.index', compact(
            'groups',
            'routes',
            'setting',
            'logs',
            'logStats',
            'logStatus',
            'logSearch',
            'gatewayPresets',
            'defaultGatewayUrl',
            'registeredHost'
        ));
    }

    // 2. Cek status koneksi server.js WA Gateway
    public function gatewayStatus(Request $request, WhatsappService $whatsappService)
    {
        $gatewayUrl = $this->resolveGatewayUrl($request->query('gateway_url'));
        $status = $whatsappService->checkGatewayStatus($gatewayUrl);

        if ($status['reachable']) {
            if ($status['ready'] || ($status['status_code'] === 200)) {
                return response()->json([
                    'success' => true,
                    'reachable' => true,
                    'ready' => (bool) $status['ready'],
                    'gateway_url' => $gatewayUrl,
                    'message' => $status['message'],
                ]);
            }

            return response()->json([
                'success' => false,
                'reachable' => true,
                'ready' => false,
                'gateway_url' => $gatewayUrl,
                'message' => $status['message'],
            ], ($status['status_code'] ?? 502) === 401 ? 401 : 502);
        }

        return response()->json([
            'success' => false,
            'reachable' => false,
            'ready' => false,
            'gateway_url' => $gatewayUrl,
            'message' => $status['message'],
        ], 503);
    }

    // 3. Ambil daftar grup langsung dari server.js (/groups) untuk dipilih di form
    public function fetchGatewayGroups(Request $request)
    {
        $gatewayUrl = $this->resolveGatewayUrl($request->query('gateway_url'));

        try {
            $response = Http::timeout(15)->withHeaders([
                'x-api-key' => config('whatsapp.api_key', 'my-secret-key'),
            ])->get($gatewayUrl . '/groups');

            if ($response->successful()) {
                $result = $response->json();

                return response()->json([
                    'success' => true,
                    'gateway_url' => $gatewayUrl,
                    'total' => $result['total'] ?? count($result['data'] ?? []),
                    'data' => $result['data'] ?? [],
                ]);
            }

            $body = $response->json();
            $errMsg = $body['message'] ?? $body['error'] ?? $response->body();

            return response()->json([
                'success' => false,
                'gateway_url' => $gatewayUrl,
                'message' => 'Gagal mengambil grup dari gateway: ' . $errMsg,
            ], $response->status() >= 400 ? $response->status() : 502);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'gateway_url' => $gatewayUrl,
                'message' => 'Koneksi ke ' . $gatewayUrl . ' gagal: ' . $e->getMessage(),
            ], 503);
        }
    }

    // 4. Sync / Ambil Semua Grup dari Node.js WA Gateway ke Database
    public function syncGroups(Request $request)
    {
        try {
            $gatewayUrl = $this->resolveGatewayUrl($request->query('gateway_url'));

            $response = Http::timeout(15)->withHeaders([
                'x-api-key' => config('whatsapp.api_key', 'my-secret-key'),
            ])->get($gatewayUrl . '/groups');

            if ($response->successful()) {
                $result = $response->json();
                $synced = 0;

                if (isset($result['data']) && is_array($result['data'])) {
                    $factoryCode = FactoryContext::current($request->user(), $request);
                    foreach ($result['data'] as $group) {
                        if (empty($group['id'])) {
                            continue;
                        }
                        WhatsappGroup::updateOrCreate(
                            [
                                'factory_code' => $factoryCode,
                                'code_group' => $group['id'],
                            ],
                            ['name' => $group['name'] ?? 'Grup WhatsApp']
                        );
                        $synced++;
                    }
                }

                return back()->with('success', "Berhasil menyinkronkan {$synced} grup WhatsApp dari {$gatewayUrl}!");
            }

            return back()->with('error', 'Gagal mengambil data dari Node.js Gateway. (Respon: ' . $response->body() . ')');
        } catch (\Throwable $e) {
            return back()->with('error', 'Terjadi kesalahan koneksi: ' . $e->getMessage());
        }
    }

    // 5. Tambah WhatsApp Group dari Form
    public function storeGroup(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code_group' => [
                'required',
                'string',
                'max:255',
                'regex:/^.+@g\.us$/i',
                Rule::unique('whatsapp_groups', 'code_group')->where('factory_code', $factoryCode),
            ],
        ], [
            'name.required' => 'Nama grup wajib diisi.',
            'code_group.required' => 'Group ID (JID) wajib diisi.',
            'code_group.regex' => 'Format Group ID (JID) harus diakhiri dengan @g.us (contoh: 120363xxxxxx@g.us).',
            'code_group.unique' => 'Group ID (JID) tersebut sudah terdaftar di factory ini.',
        ]);

        $hasDefault = WhatsappGroup::where('factory_code', $factoryCode)->where('is_default', true)->exists();

        $group = WhatsappGroup::create([
            'factory_code' => $factoryCode,
            'name' => trim($validated['name']),
            'code_group' => trim($validated['code_group']),
            'is_default' => !$hasDefault,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Grup WhatsApp berhasil ditambahkan!',
            'data' => $group,
        ]);
    }

    // 6. Update WhatsApp Group
    public function updateGroup(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $group = WhatsappGroup::where('factory_code', $factoryCode)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code_group' => [
                'required',
                'string',
                'max:255',
                'regex:/^.+@g\.us$/i',
                Rule::unique('whatsapp_groups', 'code_group')
                    ->where('factory_code', $factoryCode)
                    ->ignore($group->id),
            ],
        ], [
            'name.required' => 'Nama grup wajib diisi.',
            'code_group.required' => 'Group ID (JID) wajib diisi.',
            'code_group.regex' => 'Format Group ID (JID) harus diakhiri dengan @g.us.',
            'code_group.unique' => 'Group ID (JID) sudah dipakai grup lain di factory ini.',
        ]);

        $group->update([
            'name' => trim($validated['name']),
            'code_group' => trim($validated['code_group']),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data grup WhatsApp berhasil diperbarui!',
            'data' => $group,
        ]);
    }

    // 7. Hapus WhatsApp Group
    public function destroyGroup(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $group = WhatsappGroup::where('factory_code', $factoryCode)->findOrFail($id);
        $wasDefault = (bool) $group->is_default;
        $group->delete();

        if ($wasDefault) {
            $nextGroup = WhatsappGroup::where('factory_code', $factoryCode)->first();
            if ($nextGroup) {
                $nextGroup->update(['is_default' => true]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Grup WhatsApp berhasil dihapus!',
        ]);
    }

    // 8. Jadikan grup sebagai Default Fallback
    public function setDefaultGroup(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $group = WhatsappGroup::where('factory_code', $factoryCode)->findOrFail($id);

        DB::transaction(function () use ($factoryCode, $group) {
            WhatsappGroup::where('factory_code', $factoryCode)->update(['is_default' => false]);
            $group->update(['is_default' => true]);
        });

        return response()->json([
            'success' => true,
            'message' => "Grup \"{$group->name}\" ditetapkan sebagai Default Group.",
        ]);
    }

    // 9. Update Mode Pengiriman (Running vs Testing / Sandbox)
    public function updateSettings(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $validated = $request->validate([
            'mode' => ['required', 'in:running,testing'],
            'test_group_id' => [
                'nullable',
                'required_if:mode,testing',
                Rule::exists('whatsapp_groups', 'id')->where('factory_code', $factoryCode),
            ],
        ], [
            'mode.required' => 'Mode pengiriman wajib dipilih.',
            'mode.in' => 'Mode pengiriman tidak valid.',
            'test_group_id.required_if' => 'Pilih Group Testing terlebih dahulu sebelum mengaktifkan Mode Testing.',
            'test_group_id.exists' => 'Group Testing yang dipilih tidak valid untuk factory ini.',
        ]);

        $setting = WhatsappSetting::current($factoryCode);
        $setting->update([
            'mode' => $validated['mode'],
            'test_group_id' => $validated['test_group_id'] ?: null,
        ]);

        $modeLabel = $validated['mode'] === 'testing' ? 'Mode Testing (Sandbox)' : 'Mode Running (Produksi)';

        return response()->json([
            'success' => true,
            'message' => "Pengaturan mode berhasil diubah ke {$modeLabel}.",
            'data' => $setting->fresh('testGroup'),
        ]);
    }

    // 10. Simpan Mapping Event -> Grup Tujuan & Status Aktif
    public function updateRoute(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $route = WhatsappRoute::where('factory_code', $factoryCode)->findOrFail($id);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', Rule::exists('whatsapp_groups', 'id')->where('factory_code', $factoryCode)],
        ]);

        $route->update([
            'is_active' => (bool) $validated['is_active'],
        ]);

        $route->groups()->sync($validated['group_ids'] ?? []);

        return response()->json([
            'success' => true,
            'message' => "Aturan kirim untuk \"{$route->label}\" berhasil disimpan!",
        ]);
    }

    // 11. Test kirim langsung ke grup tertentu (Daftar Grup)
    public function testSendGroup(Request $request, $id, WhatsappService $whatsappService)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $group = WhatsappGroup::where('factory_code', $factoryCode)->findOrFail($id);
        $gatewayUrl = $this->resolveGatewayUrl($request->input('gateway_url'));

        $sent = $whatsappService->sendGroupMessage(
            "✅ Test koneksi langsung ke grup *{$group->name}* ({$factoryCode}) dari QCO System pada " . now()->format('d/m/Y H:i:s'),
            $group->code_group,
            'manual_test_group',
            $gatewayUrl,
            $factoryCode
        );

        if ($sent) {
            return response()->json([
                'success' => true,
                'message' => "Pesan test berhasil dikirim ke grup {$group->name} via {$gatewayUrl}!",
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => "Gagal mengirim pesan test ke {$group->name}. Cek status server.js atau log error.",
        ], 502);
    }

    // 12. Test kirim berdasarkan Event Routing & Mode (Running / Testing)
    public function testEventRoute(Request $request, $id, WhatsappService $whatsappService)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $route = WhatsappRoute::with('groups')->where('factory_code', $factoryCode)->findOrFail($id);
        $setting = WhatsappSetting::current($factoryCode)->load('testGroup');

        if (!$route->is_active) {
            return response()->json([
                'success' => false,
                'message' => "Event \"{$route->label}\" sedang nonaktif. Aktifkan terlebih dahulu untuk test.",
            ], 422);
        }

        if ($setting->mode === 'testing' && !$setting->testGroup) {
            return response()->json([
                'success' => false,
                'message' => 'Mode Testing aktif, tetapi Group Testing belum dipilih.',
            ], 422);
        }

        $sampleMsg = "🔔 *SIMULASI EVENT ({$factoryCode}): {$route->label}*\n"
            . "Event Key: `{$route->event_key}`\n"
            . 'Waktu: ' . now()->format('d/m/Y H:i:s') . "\n"
            . 'Pesan ini dikirim untuk menguji routing grup & mode pengiriman.';

        $sent = $whatsappService->sendEventMessage($route->event_key, $sampleMsg, [
            'factory_code' => $factoryCode,
        ]);

        if ($sent) {
            $targetDesc = $setting->mode === 'testing'
                ? 'Group Testing (' . ($setting->testGroup->name ?? '-') . ')'
                : ($route->groups->pluck('name')->implode(', ') ?: 'Default Group');

            return response()->json([
                'success' => true,
                'message' => "Test event \"{$route->label}\" berhasil dikirim ke: {$targetDesc}!",
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => "Gagal mengirim test event \"{$route->label}\". Cek koneksi server.js atau Tracking Log.",
        ], 502);
    }

    // 13. Endpoint webhook yang ditangkap oleh server.js (/api/wa/save-group)
    public function saveGroupWebhook(Request $request)
    {
        $providedKey = (string) $request->header('x-api-key', '');
        $validKeys = array_filter([
            (string) config('whatsapp.api_key', ''),
            (string) config('whatsapp.laravel_api_key', ''),
        ]);

        $authorized = false;
        foreach ($validKeys as $expected) {
            if ($expected !== '' && hash_equals($expected, $providedKey)) {
                $authorized = true;
                break;
            }
        }

        if (!$authorized) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'code_group' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'factory_code' => 'nullable|string|max:20',
        ]);

        $factoryCode = FactoryContext::normalize($request->input('factory_code')) ?? FactoryContext::DEFAULT_CODE;

        WhatsappGroup::updateOrCreate(
            [
                'factory_code' => $factoryCode,
                'code_group' => $request->code_group,
            ],
            ['name' => $request->name]
        );

        return response()->json(['success' => true, 'message' => 'Grup berhasil disimpan ke database Laravel!']);
    }

    // 14. Kirim ulang 1 log WhatsApp yang gagal (khusus Master)
    public function retryLog(Request $request, $id, WhatsappService $whatsappService)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $log = WhatsappLog::where('factory_code', $factoryCode)->findOrFail($id);
        $gatewayUrl = $this->resolveGatewayUrl($request->input('gateway_url'));

        $result = $whatsappService->retryLog($log, $gatewayUrl);

        if ($result['success']) {
            return response()->json($result);
        }

        return response()->json($result, $log->status === 'failed' ? 502 : 422);
    }

    // 15. Kirim ulang semua log WhatsApp berstatus failed pada factory aktif (khusus Master)
    public function retryAllFailed(Request $request, WhatsappService $whatsappService)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $gatewayUrl = $this->resolveGatewayUrl($request->input('gateway_url'));

        $result = $whatsappService->retryAllFailed($factoryCode, $gatewayUrl);

        if ($result['success']) {
            return response()->json($result);
        }

        return response()->json($result, 502);
    }
}
