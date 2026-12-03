<?php

namespace App\Http\Controllers;

use App\Services\VatanSms\OtpService;
use App\Services\VatanSms\VatanSmsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    /** POST /otp/send  { "phone": "05551234567" } */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'min:10', 'max:20']]);

        try {
            $result = $this->otp->send($data['phone']);
        } catch (VatanSmsException $e) {
            // Ayrıntıyı logla, kullanıcıya genel bir mesaj göster
            Log::error('OTP gönderilemedi', ['status' => $e->status, 'body' => $e->body]);

            return response()->json(['message' => 'Doğrulama kodu şu anda gönderilemiyor.'], 502);
        }

        if (! $result['sent']) {
            return response()->json([
                'message' => 'Lütfen yeni kod istemeden önce bekleyin.',
                'retry_after' => $result['retry_after'],
            ], 429);
        }

        return response()->json(['message' => 'Doğrulama kodu gönderildi.']);
    }

    /** POST /otp/verify  { "phone": "05551234567", "code": "123456" } */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'code' => ['required', 'digits:'.config('vatansms.otp.length')],
        ]);

        if (! $this->otp->verify($data['phone'], $data['code'])) {
            return response()->json(['message' => 'Kod hatalı veya süresi dolmuş.'], 422);
        }

        // Burada kullanıcıyı doğrulanmış olarak işaretleyin / oturum açın.
        return response()->json(['message' => 'Telefon numarası doğrulandı.']);
    }
}
