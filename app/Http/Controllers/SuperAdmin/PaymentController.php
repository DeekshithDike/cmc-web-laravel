<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Treasury\TreasuryReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly TreasuryReadService $reads) {}

    public function index(Request $request): View
    {
        [$data, $error] = $this->load($request);

        return view('superadmin.payments.index', [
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

    public function show(string $paymentId): JsonResponse
    {
        try {
            return response()->json($this->reads->payment($paymentId));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    public function csv(Request $request): StreamedResponse|JsonResponse
    {
        try {
            $data = $this->reads->payments(
                (string) $request->query('range', '7d'),
                0,
                500,
                (string) $request->query('q', ''),
                (string) $request->query('status', ''),
            );
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Payment ID', 'Order ID', 'Original price', 'Currency', 'Amount sent', 'Pay currency', 'Amount received', 'Outcome currency', 'Status', 'Created', 'Updated']);
            foreach ($data['rows'] as $row) {
                fputcsv($out, [
                    $row['payment_id'],
                    $row['order_id'],
                    $row['price_amount'],
                    $row['price_currency'],
                    $row['actually_paid'] !== '0' ? $row['actually_paid'] : $row['pay_amount'],
                    $row['pay_currency'],
                    $row['outcome_amount'],
                    $row['outcome_currency'],
                    $row['payment_status'],
                    $row['created_at'],
                    $row['updated_at'],
                ]);
            }
            fclose($out);
        }, 'payments.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function load(Request $request): array
    {
        try {
            return [$this->reads->payments(
                (string) $request->query('range', '7d'),
                (int) $request->query('page', 0),
                (int) $request->query('limit', 20),
                (string) $request->query('q', ''),
                (string) $request->query('status', ''),
            ), null];
        } catch (RuntimeException $e) {
            return [null, $e->getMessage()];
        }
    }
}
