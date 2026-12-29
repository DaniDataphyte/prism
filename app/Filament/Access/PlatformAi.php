<?php

namespace App\Filament\Access;

use App\Models\PlatformAiSetting;
use App\Services\AiConnection;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class PlatformAi extends Page
{
    protected static ?string $title = 'Platform AI settings';

    protected static ?string $slug = 'platform-ai';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.platform-ai';

    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && auth()->user()->role === 'admin';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $settings = PlatformAiSetting::findOrFail(1);
        $this->form->fill($settings->formValues($settings->provider()));
    }

    public function getSubheading(): string
    {
        $active = PlatformAiSetting::active();

        return $active ? 'Active connection · '.PlatformAiSetting::PROVIDERS[$active['provider']].' · '.$active['model'] : 'AI is currently off across the platform.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('provider')->label('Platform provider')->options(PlatformAiSetting::PROVIDERS)->required()->selectablePlaceholder(false)->live()
                ->afterStateUpdated(fn (string $state) => $this->form->fill(PlatformAiSetting::findOrFail(1)->formValues($state))),
            TextInput::make('model')->label('Model ID')->required()->maxLength(200)
                ->helperText('Enter the model identifier supplied by your provider.')->visible(fn () => ($this->data['provider'] ?? 'off') !== 'off'),
            TextInput::make('endpoint')->label('API base URL')->placeholder('https://your-provider.example/v1')->live(onBlur: true)->required()->url()
                ->visible(fn () => ($this->data['provider'] ?? '') === 'custom'),
            TextInput::make('key')->label('API key')->password()->autocomplete('new-password')->maxLength(4096)
                ->placeholder(fn () => PlatformAiSetting::findOrFail(1)->hasSavedKey($this->data['provider'] ?? 'off', $this->data['endpoint'] ?? '') ? '********' : null)
                ->helperText('Leave blank to reuse the saved key for this connection. Local endpoints may omit the key.')
                ->visible(fn () => ($this->data['provider'] ?? 'off') !== 'off'),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $input = $this->form->getState();
        try {
            PlatformAiSetting::activate($input);
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }
        $this->data['key'] = '';
        Notification::make()->success()->title('Platform AI settings saved')->send();
    }

    public function testConnection(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetValidation();
        $settings = PlatformAiSetting::findOrFail(1);
        try {
            $connection = $settings->candidate($this->data);
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }
        if (! $connection) {
            $this->addError('data.provider', 'Select a provider to test.');

            return;
        }
        try {
            app(AiConnection::class)->draft($connection, 'Return only a JSON object with string fields headline and caption.', 'Write a short test headline and caption about a sample connection check.');
            Notification::make()->success()->title('Connection test passed')->send();
        } catch (\Throwable) {
            $this->addError('data.model', 'The provider did not return a valid draft. Check the endpoint, model ID, API key and account access.');
        }
    }

    private function showErrors(ValidationException $error): void
    {
        foreach ($error->errors() as $field => $messages) {
            $this->addError('data.'.$field, $messages[0]);
        }
    }
}
