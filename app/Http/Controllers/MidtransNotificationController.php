<?php

namespace App\Http\Controllers;

use App\Http\Requests\HandleMidtransNotificationRequest;
use App\Services\DonationPaymentService;
use App\Services\MidtransSnapClient;
use Illuminate\Http\JsonResponse;

class MidtransNotificationController extends Controller
{
    public function __construct(
        private DonationPaymentService $paymentService,
        private MidtransSnapClient $midtrans,
    ) {}

    public function handle(HandleMidtransNotificationRequest $request): JsonResponse
    {
        $notification = $request->validated();

        if (! $this->midtrans->hasValidNotificationSignature($notification)) {
            abort(403);
        }

        if (! $this->paymentService->applyNotification($notification)) {
            abort(404);
        }

        return response()->json(['received' => true]);
    }
}
