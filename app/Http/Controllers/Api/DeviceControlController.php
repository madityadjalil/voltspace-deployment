<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\KontrolListrik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class DeviceControlController extends Controller
{
    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'integer', 'exists:devices,id'],
            'aksi' => ['required', 'in:on,off'],
        ]);

        $device = Device::query()->findOrFail($data['device_id']);

        return $this->sendEspCommand($request, $device, $data['aksi']);
    }

    public function status(Device $device): JsonResponse
    {
        try {
            $res = Http::timeout(5)->get('http://' . $device->ip_address . '/status');

            return response()->json($res->json());
        } catch (\Exception $e) {
            return response()->json([
                'online' => false,
                'relay' => 'OFF',
                'voltage' => 0,
                'current' => 0,
                'power' => 0,
                'energy' => 0,
            ]);
        }
    }

    public function on(Request $request, Device $device): JsonResponse
    {
        return $this->sendEspCommand($request, $device, 'on');
    }

    public function off(Request $request, Device $device): JsonResponse
    {
        return $this->sendEspCommand($request, $device, 'off');
    }

    private function sendEspCommand(Request $request, Device $device, string $aksi): JsonResponse
    {
        $url = 'http://' . $device->ip_address . '/' . $aksi;

        try {
            $res = Http::timeout(5)->get($url);
        } catch (ConnectionException $e) {
            return response()->json([
                'message' => 'Gagal terhubung ke device IoT.',
                'device' => $device->only(['id', 'name', 'type', 'ip_address', 'ruangan_id']),
                'iot_request' => [
                    'url' => $url,
                    'ok' => false,
                    'status' => null,
                    'error' => 'connection_failed',
                ],
            ], 502);
        }

    try {
        KontrolListrik::create([
            'user_id' => optional($request->user())->id,
            'ruangan_id' => $device->ruangan_id,
            'device_id' => $device->id,
            'aksi' => $aksi,
        ]);
    } catch (\Exception $e) {
    }
        return response()->json([
            'message' => 'Perintah berhasil dikirim.',
            'device' => $device->only(['id', 'name', 'type', 'ip_address', 'ruangan_id']),
            'iot_request' => [
                'url' => $url,
                'status' => $res->status(),
                'ok' => $res->successful(),
            ],
        ]);
    }
}