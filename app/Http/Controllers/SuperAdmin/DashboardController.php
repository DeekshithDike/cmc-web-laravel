<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Treasury\TreasuryReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class DashboardController extends Controller
{
    public function __construct(private readonly TreasuryReadService $reads) {}

    public function __invoke(Request $request): View
    {
        [$data, $error] = $this->load($request);

        return view('superadmin.dashboard', [
            'data' => $data,
            'error' => $error,
        ]);
    }

    public function json(Request $request): JsonResponse
    {
        [$data, $error] = $this->load($request);
        if ($error !== null) {
            return response()->json(['error' => $error], 502);
        }

        return response()->json($data);
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function load(Request $request): array
    {
        try {
            return [$this->reads->dashboard((string) $request->query('range', '7d')), null];
        } catch (RuntimeException $e) {
            return [null, $e->getMessage()];
        }
    }
}
