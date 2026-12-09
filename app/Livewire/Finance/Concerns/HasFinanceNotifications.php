<?php

namespace App\Livewire\Finance\Concerns;

use Illuminate\Validation\ValidationException;

trait HasFinanceNotifications
{
    protected function notifySuccess(string $title, string $message): void
    {
        $this->dispatch('notify', type: 'success', title: $title, message: $message);
    }

    protected function notifyError(string $title, string $message): void
    {
        $this->dispatch('notify', type: 'error', title: $title, message: $message);
    }

    protected function notifyInfo(string $title, string $message): void
    {
        $this->dispatch('notify', type: 'info', title: $title, message: $message);
    }

    protected function notifyWarning(string $title, string $message): void
    {
        $this->dispatch('notify', type: 'warning', title: $title, message: $message);
    }

    protected function validateWithToast(?array $rules = null, array $messages = [], array $attributes = []): array
    {
        try {
            return $this->validate($rules, $messages, $attributes);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->validator->errors()->all())->first() ?: 'Please fix the highlighted fields.';
            $this->notifyError('Validation Error', $firstMessage);

            throw $e;
        }
    }
}
