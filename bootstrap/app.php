<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\ForgetFlashedPasswords;
use App\Http\Middleware\RejectMalformedInput;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecureTransport;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'active' => EnsureAccountIsActive::class,
        ]);
        // Peran diperiksa sebelum data dicari, agar beda 404/403 tidak membocorkan ID mana yang ada.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureAccountIsActive::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RoleMiddleware::class);
        $middleware->append(SecureTransport::class);
        // Cookie bahasa ditulis oleh JavaScript, jadi tidak terenkripsi.
        $middleware->encryptCookies(except: [SetLocale::COOKIE]);
        $middleware->web(append: [RejectMalformedInput::class, SetLocale::class, ForgetFlashedPasswords::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
