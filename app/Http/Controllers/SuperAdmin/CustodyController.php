<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\Treasury\TreasuryCommandService;
use App\Services\Treasury\TreasuryReadService;
use App\Support\QrSvg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class CustodyController extends Controller
{
    public function __construct(
        private readonly TreasuryReadService $reads,
        private readonly TreasuryCommandService $commands,
    ) {}

    public function index(Request $request): View
    {
        [$data, $error] = $this->load();
        $topup = $request->session()->pull('treasury_topup');
        $address = is_array($topup) ? (string) ($topup['pay_address'] ?? '') : '';

        return view('superadmin.custody.index', [
            'data' => $data,
            'error' => $error,
            'topup' => $topup,
            'withdraw' => $request->session()->pull('treasury_withdraw'),
            'convert' => $request->session()->pull('treasury_convert'),
            'qr' => $address !== '' ? QrSvg::render($address) : '',
        ]);
    }

    public function json(): JsonResponse
    {
        [$data, $error] = $this->load();
        if ($error !== null) {
            return response()->json(['error' => $error], 502);
        }

        return response()->json($data);
    }

    public function topupStatus(string $paymentId): JsonResponse
    {
        try {
            return response()->json($this->reads->payment($paymentId));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    public function payoutStatus(string $payoutId): JsonResponse
    {
        try {
            $custody = $this->reads->custody();
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        foreach ($custody['payouts'] as $row) {
            if ((string) $row['id'] === $payoutId || (string) $row['batch_id'] === $payoutId) {
                return response()->json($row);
            }
        }

        return response()->json(['error' => 'Payout was not found.'], 404);
    }

    public function topup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'string', 'max:20'],
            'amount' => ['required', 'string', 'max:32'],
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);

        $result = $this->commands->topUp(
            $this->admin($request),
            $data['currency'],
            $data['amount'],
            $data['idempotency_key'],
            (string) $request->ip(),
        );

        return redirect()
            ->route('superadmin.custody')
            ->with('treasury_topup', $result)
            ->with('status', 'Deposit address is ready.');
    }

    public function previewWithdraw(Request $request): JsonResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'string', 'max:20'],
            'amount' => ['required', 'string', 'max:32'],
        ]);

        return response()->json($this->commands->previewWithdraw($data['currency'], $data['amount']));
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'string', 'max:20'],
            'amount' => ['required', 'string', 'max:32'],
            'address' => ['required', 'string', 'max:200'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'confirmed' => ['accepted'],
        ]);

        $result = $this->commands->withdraw(
            $this->admin($request),
            $data['currency'],
            $data['amount'],
            $data['address'],
            $data['idempotency_key'],
            (string) $request->ip(),
        );

        return redirect()
            ->route('superadmin.custody')
            ->with('treasury_withdraw', $result)
            ->with('status', 'Withdrawal sent to NOWPayments.');
    }

    public function convert(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_currency' => ['required', 'string', 'max:20'],
            'to_currency' => ['required', 'string', 'max:20'],
            'amount' => ['required', 'string', 'max:32'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'confirmed' => ['accepted'],
        ]);

        $result = $this->commands->convert(
            $this->admin($request),
            $data['from_currency'],
            $data['to_currency'],
            $data['amount'],
            $data['idempotency_key'],
            (string) $request->ip(),
        );

        return redirect()
            ->route('superadmin.custody')
            ->with('treasury_convert', $result)
            ->with('status', 'Conversion sent to NOWPayments.');
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function load(): array
    {
        try {
            return [$this->reads->custody(), null];
        } catch (RuntimeException $e) {
            return [null, $e->getMessage()];
        }
    }

    private function admin(Request $request): SuperAdmin
    {
        /** @var SuperAdmin $admin */
        $admin = $request->user('superadmin');

        return $admin;
    }
}
