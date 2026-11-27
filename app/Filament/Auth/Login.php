<?php

namespace App\Filament\Auth;

use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Facades\Filament;
use Filament\Forms\Form;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        if (! Filament::auth()->attempt($this->getCredentialsFromFormData($data), true)) {
            $this->throwFailureValidationException();
        }

        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->canLogin()) {
            $status = $user instanceof User ? $user->status : null;
            $isGuest = $user instanceof User && $user->isGuest();
            Filament::auth()->logout();

            $message = match (true) {
                $isGuest => 'Guest players cannot sign in. Ask a tournament manager if you need changes to your entry.',
                $status === 'pending' => 'Your application is waiting for admin approval. You can sign in after it is accepted.',
                ! ($user instanceof User) => __('filament-panels::pages/auth/login.messages.failed'),
                default => 'This account is not active.',
            };

            throw ValidationException::withMessages([
                'data.email' => $message,
            ]);
        }

        session()->regenerate();

        if (! $user->canEnterAdmin()) {
            return app(HomeLoginResponse::class);
        }

        return app(LoginResponse::class);
    }

    /**
     * @return array<int | string, string | Form>
     */
    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        $this->getEmailFormComponent(),
                        $this->getPasswordFormComponent(),
                    ])
                    ->statePath('data'),
            ),
        ];
    }
}
