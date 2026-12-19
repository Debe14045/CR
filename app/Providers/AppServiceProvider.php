<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Stack trace di log tidak memuat nilai argumen fungsi (bisa berisi password).
        ini_set('zend.exception_ignore_args', '1');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        $this->configureSecurity();

        // Test gagal bila ada relasi yang dimuat satu per satu (N+1).
        Model::preventLazyLoading($this->app->runningUnitTests());
    }

    private function configureSecurity(): void
    {
        if ($proxies = config('security.trusted_proxies')) {
            TrustProxies::at(array_map('trim', explode(',', $proxies)));
        }

        if (config('security.force_https')) {
            URL::forceScheme('https');
        }

        // Di server, semua tautan (email reset, notifikasi) memakai APP_URL, bukan header Host yang bisa dipalsukan.
        if (!$this->app->environment('local', 'testing')) {
            URL::useOrigin(config('app.url'));
        }

        ResetPassword::toMailUsing(function ($user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);

            return (new MailMessage)
                ->subject('Atur Ulang Password')
                ->greeting('Halo ' . $user->name . ',')
                ->line('Kami menerima permintaan untuk mengatur ulang password akun Anda.')
                ->action('Atur Ulang Password', $url)
                ->line('Tautan ini berlaku ' . config('auth.passwords.users.expire') . ' menit dan hanya bisa dipakai sekali.')
                ->line('Abaikan email ini jika Anda tidak memintanya.')
                ->salutation('Salam, PT. ITPI Technology');
        });
    }
}
