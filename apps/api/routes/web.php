<?php

use App\Http\Controllers\AccountController as Account;
use App\Http\Controllers\InvitationController as Invite;
use App\Http\Controllers\MemberController as Team;
use App\Http\Controllers\WorkspaceController as Studio;
use App\Http\Middleware\Eligible;
use App\Http\Middleware\ResolveWorkspace;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::middleware('throttle:identity')->group(function () {
        Route::post('auth/register', [Account::class, 'register']);
        Route::post('auth/login', [Account::class, 'login']);
        Route::post('auth/forgot-password', [Account::class, 'forgot']);
        Route::post('auth/reset-password', [Account::class, 'reset']);
    });
    Route::middleware(['auth:sanctum', Eligible::class])->group(function () {
        Route::post('auth/logout', [Account::class, 'logout']);
        Route::get('auth/me', [Account::class, 'me']);
        Route::post('auth/email/resend', [Account::class, 'resend'])->middleware('throttle:mail');
        Route::get('auth/email/verify/{id}/{hash}', [Account::class, 'verify'])->name('verification.verify')->middleware('signed');
        Route::post('auth/confirm-password', [Account::class, 'confirm'])->middleware('throttle:identity');
        Route::middleware('verified')->group(function () {
            Route::get('profile', [Account::class, 'me']);
            Route::patch('profile', [Account::class, 'update']);
            Route::put('profile/password', [Account::class, 'change'])->middleware('throttle:identity');
            Route::get('workspaces', [Studio::class, 'index']);
            Route::post('workspaces', [Studio::class, 'create'])->middleware('throttle:10,1');
            Route::post('invitations/accept', [Invite::class, 'accept'])->middleware('throttle:10,1');
            Route::prefix('workspaces/{workspace}')->middleware(ResolveWorkspace::class)->group(function () {
                Route::get('/', [Studio::class, 'show']);
                Route::patch('/', [Studio::class, 'update']);
                Route::post('switch', [Studio::class, 'select']);
                Route::post('leave', [Team::class, 'leave']);
                Route::post('transfer-ownership', [Team::class, 'transfer']);
                Route::get('members', [Team::class, 'index']);
                Route::get('members/{member}', [Team::class, 'show']);
                Route::patch('members/{member}', [Team::class, 'update']);
                Route::delete('members/{member}', [Team::class, 'remove']);
                Route::get('roles', [Team::class, 'roles']);
                Route::get('permissions', [Team::class, 'permissions']);
                Route::put('members/{member}/roles', [Team::class, 'assign']);
                Route::get('invitations', [Invite::class, 'index']);
                Route::post('invitations', [Invite::class, 'create'])->middleware('throttle:mail');
                Route::post('invitations/{invitation}/resend', [Invite::class, 'resend'])->middleware('throttle:mail');
                Route::delete('invitations/{invitation}', [Invite::class, 'revoke']);
            });
        });
    });
});
