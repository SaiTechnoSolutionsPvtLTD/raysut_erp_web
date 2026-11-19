<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div class="rmsc-login">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');

        .rmsc-login {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            overflow-y: auto;
            background: #f5f6f8;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            -webkit-font-smoothing: antialiased;
            color: #1f2937;
        }

        .rmsc-login *, .rmsc-login *::before, .rmsc-login *::after {
            box-sizing: border-box;
        }

        .rmsc-card {
            width: 100%;
            max-width: 400px;
            margin: auto;
            padding: 36px 32px 28px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            box-shadow: 0 10px 30px -12px rgba(15, 23, 42, 0.12);
        }

        .rmsc-logo {
            display: block;
            height: 44px;
            width: auto;
            margin: 0 auto 24px;
            object-fit: contain;
        }

        .rmsc-title {
            margin: 0;
            text-align: center;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #111827;
        }

        .rmsc-sub {
            margin: 6px 0 0;
            text-align: center;
            font-size: 13px;
            line-height: 1.5;
            color: #6b7280;
        }

        .rmsc-status {
            margin-top: 16px;
            font-size: 12px;
            font-weight: 500;
            color: #16a34a;
        }

        .rmsc-form {
            margin-top: 24px;
        }

        .rmsc-field + .rmsc-field {
            margin-top: 16px;
        }

        .rmsc-label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 600;
            color: #374151;
        }

        .rmsc-input-wrap {
            position: relative;
        }

        .rmsc-login .rmsc-input {
            display: block;
            width: 100%;
            height: 44px;
            margin: 0;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            background: #ffffff;
            font-family: inherit;
            font-size: 14px;
            color: #111827;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .rmsc-login .rmsc-input::placeholder {
            color: #9ca3af;
        }

        .rmsc-login .rmsc-input:focus {
            border-color: #ed1c24;
            box-shadow: 0 0 0 3px rgba(237, 28, 36, 0.12);
        }

        .rmsc-login .rmsc-input.has-eye {
            padding-right: 44px;
        }

        .rmsc-eye {
            position: absolute;
            top: 50%;
            right: 6px;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            padding: 0;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #9ca3af;
            cursor: pointer;
            transition: color 0.15s ease;
        }

        .rmsc-eye:hover {
            color: #374151;
        }

        .rmsc-eye:focus-visible {
            outline: 2px solid #ed1c24;
        }

        .rmsc-eye svg {
            width: 18px;
            height: 18px;
        }

        .rmsc-error ul {
            list-style: none;
            margin: 6px 0 0;
            padding: 0;
            font-size: 12px;
            font-weight: 500;
            color: #dc2626;
        }

        .rmsc-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 16px;
        }

        .rmsc-remember {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #4b5563;
            cursor: pointer;
            user-select: none;
        }

        .rmsc-login .rmsc-check {
            width: 16px;
            height: 16px;
            margin: 0;
            accent-color: #ed1c24;
            cursor: pointer;
        }

        .rmsc-forgot {
            font-size: 13px;
            font-weight: 600;
            color: #ed1c24;
            text-decoration: none;
        }

        .rmsc-forgot:hover {
            text-decoration: underline;
        }

        .rmsc-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            height: 46px;
            margin-top: 22px;
            padding: 0 20px;
            border: 0;
            border-radius: 10px;
            background: #ed1c24;
            color: #ffffff;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }

        .rmsc-btn:hover {
            background: #d3151c;
        }

        .rmsc-btn[disabled] {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .rmsc-spin {
            width: 16px;
            height: 16px;
            animation: rmsc-spin 800ms linear infinite;
        }

        @keyframes rmsc-spin {
            to { transform: rotate(360deg); }
        }

        .rmsc-footer {
            margin-top: 24px;
            text-align: center;
            font-size: 11px;
            color: #9ca3af;
        }

        @media (max-width: 480px) {
            .rmsc-login { padding: 16px; }
            .rmsc-card { padding: 28px 20px 22px; }
        }
    </style>

    <div class="rmsc-card">
        <img src="{{ asset('images/rmsc-logo-full-transparent.png') }}" alt="Raysut Marketing &amp; Supply Co. LLC" class="rmsc-logo">

        <h1 class="rmsc-title">Welcome to RMSC ERP</h1>
        <p class="rmsc-sub">Sign in to continue to your account.</p>

        <!-- Session Status -->
        @if (session('status'))
            <div class="rmsc-status">
                <x-auth-session-status :status="session('status')" />
            </div>
        @endif

        <form wire:submit="login" class="rmsc-form">
            <!-- Username or Email -->
            <div class="rmsc-field">
                <label for="email" class="rmsc-label">Username or Email</label>
                <div class="rmsc-input-wrap">
                    <input wire:model="form.email" id="email" class="rmsc-input" type="text" name="email" required autofocus autocomplete="username" placeholder="Enter your email or username" />
                </div>
                <div class="rmsc-error"><x-input-error :messages="$errors->get('form.email')" /></div>
            </div>

            <!-- Password -->
            <div class="rmsc-field" x-data="{ showPassword: false }">
                <label for="password" class="rmsc-label">Password</label>
                <div class="rmsc-input-wrap">
                    <input wire:model="form.password" id="password" class="rmsc-input has-eye" type="password" x-bind:type="showPassword ? 'text' : 'password'" name="password" required autocomplete="current-password" placeholder="Enter your password" />
                    <button type="button" class="rmsc-eye" @click="showPassword = !showPassword" x-bind:aria-label="showPassword ? 'Hide password' : 'Show password'">
                        <svg x-show="!showPassword" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <svg x-show="showPassword" style="display: none;" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a10.018 10.018 0 013.842-.813c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21M3 3l18 18"/></svg>
                    </button>
                </div>
                <div class="rmsc-error"><x-input-error :messages="$errors->get('form.password')" /></div>
            </div>

            <!-- Remember Me / Forgot -->
            <div class="rmsc-row">
                <label for="remember" class="rmsc-remember">
                    <input wire:model="form.remember" id="remember" class="rmsc-check" type="checkbox" name="remember">
                    <span>Remember me</span>
                </label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" wire:navigate class="rmsc-forgot">Forgot password?</a>
                @endif
            </div>

            <button type="submit" class="rmsc-btn" wire:loading.attr="disabled" wire:target="login">
                <svg wire:loading wire:target="login" class="rmsc-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle style="opacity:.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.9" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                <span wire:loading.remove wire:target="login">Sign In</span>
                <span wire:loading wire:target="login">Signing in…</span>
            </button>
        </form>

        <div class="rmsc-footer">
            &copy; {{ date('Y') }} Raysut Marketing &amp; Supply Co. LLC
        </div>
    </div>
</div>