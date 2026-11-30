<?php

namespace App\Http\Controllers;

use App\Models\OfflineSyncTransaction;
use App\Services\OfflineSync\OfflineSyncKey;
use App\Services\OfflineSync\OfflineSyncProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OfflineSyncController extends Controller
{
    /** Lightweight authenticated health check used for real connectivity detection. */
    public function ping(Request $request): JsonResponse
    {
        return $this->json(['ok' => true, 'user_id' => $request->user()->id, 'server_time' => now()->toIso8601String()]);
    }

    /** The account's offline encryption key; the browser stores it as a non-extractable key. */
    public function key(Request $request): JsonResponse
    {
        return $this->json([
            'user_id' => $request->user()->id,
            'key' => base64_encode(OfflineSyncKey::forUser($request->user())),
            'algorithm' => 'AES-GCM',
            'max_avatar_bytes' => OfflineSyncProcessor::MAX_AVATAR_BYTES,
        ]);
    }

    public function store(Request $request, OfflineSyncProcessor $processor): JsonResponse
    {
        // Same-origin script only: a cross-site form cannot send this header or a JSON body
        // without a CORS preflight, and the payload must be encrypted with the account key.
        abort_unless($request->header('X-IQAMS-Sync') === '1' && $request->isJson(), 400, 'Invalid synchronization request.');

        $envelope = $request->validate([
            'uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::in(OfflineSyncProcessor::TYPES)],
            'user_id' => ['required', 'integer'],
            'created_at' => ['nullable', 'date'],
            'iv' => ['required', 'string', 'max:64'],
            'data' => ['required', 'string', 'max:'.(int) ceil(OfflineSyncProcessor::MAX_AVATAR_BYTES * 1.5)],
        ]);

        if ((int) $envelope['user_id'] !== $request->user()->id) {
            return $this->json(['status' => 'wrong_user', 'message' => 'Signed in as a different account. The change stays saved on this device.'], 409);
        }

        [$status, $body] = $processor->process($request->user(), $envelope);

        return $this->json($body, $status);
    }

    public function resolve(Request $request, OfflineSyncTransaction $transaction, OfflineSyncProcessor $processor): JsonResponse
    {
        $choice = $request->validate(['choice' => ['required', Rule::in(['client', 'server'])]])['choice'];

        return $this->json($processor->resolve($request->user(), $transaction, $choice));
    }

    /** Authorized review of conflicts and rejections across accounts (no payload contents). */
    public function review(Request $request): View
    {
        $status = $request->query('status', OfflineSyncTransaction::CONFLICT);
        $transactions = OfflineSyncTransaction::query()
            ->with('user:id,username,name')
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.offline-sync.index', [
            'transactions' => $transactions,
            'status' => $status,
            'counts' => OfflineSyncTransaction::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
