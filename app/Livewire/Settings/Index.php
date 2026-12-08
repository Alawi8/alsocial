<?php

namespace App\Livewire\Settings;

use App\Models\ErrorLog;
use App\Models\Setting;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Settings')]
class Index extends Component
{
    /** @var array<string, bool> */
    public array $values = [];

    /** @var array<int, array<string, mixed>> */
    public array $errors = [];

    public bool $showErrorLog = true;

    public function mount(): void
    {
        $this->values = Setting::booleans();
        $this->showErrorLog = Setting::bool('ui.show_error_logs', true);
        $this->loadErrors();
    }

    public function toggle(string $key): void
    {
        $current = (bool) ($this->values[$key] ?? false);
        $this->values[$key] = ! $current;

        Setting::set($key, ! $current, 'bool', $this->groupFor($key));

        $this->dispatch('notify', message: __('settings.saved'), type: 'success');
    }

    public function clearErrors(): void
    {
        ErrorLog::query()->delete();
        $this->errors = [];

        $this->dispatch('notify', message: __('settings.errors_cleared'), type: 'success');
    }

    public function refreshErrors(): void
    {
        $this->loadErrors();
    }

    private function loadErrors(): void
    {
        if (! Setting::bool('ui.show_error_logs', true)) {
            $this->errors = [];

            return;
        }

        $this->errors = ErrorLog::query()
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (ErrorLog $log) => [
                'id' => $log->id,
                'message' => $log->message,
                'exception' => $log->exception,
                'url' => $log->url,
                'method' => $log->method,
                'user_id' => $log->user_id,
                'at' => $log->created_at?->diffForHumans(),
            ])
            ->all();
    }

    private function groupFor(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'ui.') => 'errors',
            default => 'features',
        };
    }

    public function render()
    {
        return view('livewire.settings.index', [
            'features' => [
                'features.analytics' => __('settings.features.analytics'),
                'features.scheduling' => __('settings.features.scheduling'),
                'features.import' => __('settings.features.import'),
                'features.bulk_delete' => __('settings.features.bulk_delete'),
            ],
            'errorSettings' => [
                'ui.show_errors' => __('settings.errors_settings.show_errors'),
                'ui.show_error_logs' => __('settings.errors_settings.show_error_logs'),
                'ui.show_api_raw' => __('settings.errors_settings.show_api_raw'),
            ],
        ]);
    }
}
