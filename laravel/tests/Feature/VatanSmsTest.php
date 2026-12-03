<?php

namespace Tests\Feature;

use App\Notifications\OrderShipped;
use App\Services\VatanSms\Format;
use App\Services\VatanSms\VatanSmsClient;
use App\Services\VatanSms\VatanSmsException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Gerçek API'ye istek atmaz (Http::fake). İsteklerin doğru biçimde oluşturulduğunu doğrular.
 */
class VatanSmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'vatansms.api_key' => 'test-key',
            'vatansms.sender' => 'BASLIK',
            'vatansms.reg_id' => '1234567890',
            'vatansms.base_url' => 'https://api.vatansms.net',
        ]);
        $this->app->forgetInstance(VatanSmsClient::class);
    }

    private function smsOk(): array
    {
        return ['id' => 16589, 'code' => 200, 'status' => 'success', 'description' => 'SMS gönderimi başarıyla tamamlandı.', 'quantity' => 99, 'numberCount' => 1, 'amount' => 1];
    }

    public function test_sms_requests_send_api_key_in_body(): void
    {
        Http::fake(['api.vatansms.net/api/v1/otp' => Http::response($this->smsOk())]);

        app(VatanSmsClient::class)->sendOtp('BASLIK', '0555 123 45 67', 'Kodunuz: 123456');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.vatansms.net/api/v1/otp'
            && $r['api_key'] === 'test-key'
            && $r['sender'] === 'BASLIK'
            && $r['phones'] === ['+905551234567']);
    }

    public function test_whatsapp_requests_send_api_key_in_header(): void
    {
        Http::fake(['api.vatansms.net/bulk/wp/nton' => Http::response([
            'code' => 200, 'status' => 'OK', 'description' => 'NtoN messages sent successfully',
            'reports' => [['reportId' => 'abc', 'phone' => '+905551234567']],
        ])]);

        $res = app(VatanSmsClient::class)->sendWhatsApp('1234567890', ['05551234567' => 'Merhaba']);

        $this->assertSame('abc', $res['reports'][0]['reportId']);
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Key', 'test-key')
            && $r['messages'][0] === ['reg_id' => '1234567890', 'target' => '+905551234567', 'message' => 'Merhaba']
            && ! isset($r['api_key']));
    }

    public function test_legacy_error_status_throws(): void
    {
        Http::fake(['*' => Http::response(['code' => 400, 'status' => 'ERROR', 'description' => 'Invalid sender name'], 400)]);

        $this->expectException(VatanSmsException::class);
        $this->expectExceptionMessage('Invalid sender name');

        app(VatanSmsClient::class)->sendOtp('YANLIS', '05551234567', 'x');
    }

    public function test_scheduled_sms_uses_turkey_time(): void
    {
        Http::fake(['*' => Http::response($this->smsOk())]);

        app(VatanSmsClient::class)->sendSmsNtoN('BASLIK', ['05551234567' => 'Hatırlatma'],
            sendAt: Carbon::parse('2026-12-17T10:15:00Z'));

        Http::assertSent(fn (Request $r) => $r['send_time'] === '2026-12-17 13:15:00'
            && $r['phones'] === [['phone' => '+905551234567', 'message' => 'Hatırlatma']]);
    }

    public function test_format_helpers(): void
    {
        $this->assertSame('+905551234567', Format::phone('0 (555) 123 45 67'));
        $this->assertSame('+905551234567', Format::phone('+905551234567'));
        $this->assertSame('2026-12-17T13:15:00+03:00', Format::wpSendDate(Carbon::parse('2026-12-17T10:15:00Z')));
    }

    public function test_otp_send_and_verify_flow(): void
    {
        Http::fake(['*' => Http::response($this->smsOk())]);

        $this->postJson('/otp/send', ['phone' => '05551234567'])->assertOk();

        // Gönderilen SMS'ten kodu çek
        $sent = Http::recorded()->first()[0];
        preg_match('/(\d{6})/', $sent['message'], $m);
        $code = $m[1];

        $this->postJson('/otp/verify', ['phone' => '05551234567', 'code' => $code === '000000' ? '111111' : '000000'])
            ->assertStatus(422);
        $this->postJson('/otp/verify', ['phone' => '05551234567', 'code' => $code])->assertOk();
        // Kod tek kullanımlık
        $this->postJson('/otp/verify', ['phone' => '05551234567', 'code' => $code])->assertStatus(422);
    }

    public function test_otp_resend_cooldown(): void
    {
        Http::fake(['*' => Http::response($this->smsOk())]);

        $this->postJson('/otp/send', ['phone' => '05551234567'])->assertOk();
        $this->postJson('/otp/send', ['phone' => '05551234567'])->assertStatus(429)->assertJsonStructure(['retry_after']);
        Http::assertSentCount(1);
    }

    public function test_order_shipped_notification_goes_to_whatsapp(): void
    {
        Http::fake(['*' => Http::response(['code' => 200, 'status' => 'OK', 'reports' => []])]);

        Notification::route('vatanWhatsApp', '05551234567')
            ->notifyNow(new OrderShipped('SP-1', 'Kargo', '42'));

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/bulk/wp/nton')
            && str_contains($r['messages'][0]['message'], 'SP-1'));
    }

    public function test_sms_report_and_summary(): void
    {
        Http::fake([
            'api.vatansms.net/api/v1/report/detail' => Http::response(['code' => 200, 'status' => 'success', 'data' => [
                ['id' => 1, 'phone' => '905551234567', 'message' => 'x', 'status_description' => 'İletim başarılı.', 'result_time' => '', 'created_at' => ''],
            ]]),
            'api.vatansms.net/api/v1/report/single' => Http::response(['code' => 200, 'status' => 'success', 'data' => ['id' => 0]]),
        ]);

        $client = app(VatanSmsClient::class);
        $this->assertSame('İletim başarılı.', $client->smsReport(16589)[0]['status_description']);
        $this->assertNull($client->smsReportSummary(999)); // bulunamayan id -> boş özet -> null

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/report/detail')
            && $r['api_key'] === 'test-key' && $r['report_id'] === 16589);
    }

    public function test_whatsapp_report_uses_header_and_query(): void
    {
        Http::fake(['*' => Http::response(['wp' => [['state' => 3]], 'wpTotalCount' => 1, 'sms' => null, 'smsTotalCount' => 0, 'status' => 200])]);

        $rows = app(VatanSmsClient::class)->whatsAppReport('abc-uuid');

        $this->assertSame(3, $rows[0]['state']);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && str_contains($r->url(), '/reports?')
            && str_contains($r->url(), 'source=1')
            && str_contains($r->url(), 'report_id=abc-uuid')
            && $r->hasHeader('X-Api-Key', 'test-key'));
    }

    public function test_blacklist_sends_phone_with_country_code(): void
    {
        Http::fake(['*' => Http::response(['code' => 200, 'status' => 'success', 'data' => 'ok'])]);

        app(VatanSmsClient::class)->addToBlacklist('0555 123 45 67');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/v1/add/blacklist')
            && $r['phone'] === '+905551234567');
    }

    public function test_create_sub_user_sends_json_body_and_returns_id(): void
    {
        Http::fake([
            'api.vatansms.net/subuser' => Http::sequence()
                ->push(['status' => 200, 'data' => 'işlem başarılı'])
                ->push(['status' => 200, 'data' => [['id' => 5821, 'username' => 'kadikoy_sube']]]),
        ]);

        $id = app(VatanSmsClient::class)->createSubUser([
            'name' => 'Kadıköy', 'surname' => 'Şubesi', 'username' => 'kadikoy_sube', 'password' => 'x!7a',
            'phone' => '0555 123 45 67', 'email' => 'k@example.com', 'senders' => [16428],
        ]);

        $this->assertSame(5821, $id);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subuser')
            && $r->hasHeader('X-Api-Key', 'test-key')
            && $r['phone'] === '+905551234567' && $r['senders'] === [16428]
            && ! str_contains($r->url(), '?'));
    }

    public function test_delete_sub_user_returns_message(): void
    {
        Http::fake(['*' => Http::response(['status' => 200, 'data' => 'Alt kullanıcıya ait tüm veriler silindi. '])]);

        $this->assertStringStartsWith('Alt kullanıcıya', app(VatanSmsClient::class)->deleteSubUser(5821));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subuser/5821'));
    }
}
