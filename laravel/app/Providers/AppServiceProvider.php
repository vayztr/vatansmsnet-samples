<?php

namespace App\Providers;

use App\Services\VatanSms\VatanSmsClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // VatanSmsClient'ı config/vatansms.php değerleriyle tek örnek olarak kaydet;
        // controller, servis ve bildirim kanallarına otomatik enjekte edilir.
        $this->app->singleton(VatanSmsClient::class, fn () => new VatanSmsClient(
            apiKey: (string) config('vatansms.api_key'),
            baseUrl: config('vatansms.base_url'),
            timeout: config('vatansms.timeout'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
