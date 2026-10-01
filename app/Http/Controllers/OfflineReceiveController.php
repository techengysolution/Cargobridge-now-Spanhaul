<?php

namespace App\Http\Controllers;

use App\Services\OfflineReceivingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The door a warehouse phone uses when the signal comes back.
 *
 * It answers JSON per capture — applied, conflict, unknown, invalid — so the
 * queue on the phone can show the clerk exactly what happened to each carton,
 * and a conflict can be left standing until they decide which record is true.
 */
class OfflineReceiveController extends Controller
{
    public function store(Request $request, OfflineReceivingService $service): JsonResponse
    {
        $validated = $request->validate([
            'captures' => ['required', 'array', 'min:1', 'max:50'],
            'captures.*.client_id' => ['required', 'string', 'max:64'],
            'captures.*.kind' => ['required', 'string', 'in:receive,unidentified'],
            'captures.*.package_id' => ['nullable', 'integer'],
            'captures.*.payload' => ['required', 'array'],
            'captures.*.captured_at' => ['nullable', 'date'],
            'captures.*.override' => ['nullable', 'boolean'],
        ]);

        $results = $service->apply($request->user(), $validated['captures']);

        return response()->json(['results' => $results]);
    }
}
