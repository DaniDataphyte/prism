<?php

namespace App\Filament\Access;

use App\Models\LibrarySource;
use App\Models\Project;
use App\Models\Source;
use App\Models\SourceTag;
use App\Models\SourceType;
use App\Services\SourceLibrary;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SourceLibraryPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Source library';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'source-library';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected string $view = 'filament.pages.access-table';

    public static function canAccess(): bool
    {
        return auth()->user()?->canSubmitSources() ?? false;
    }

    private function taxonomy(): array
    {
        $name = fn () => TextInput::make('name')->required()->maxLength(150);

        return [
            Select::make('source_type_id')->label('Type')->options(fn () => SourceType::orderBy('name')->pluck('name', 'id'))->required()->exists('source_types', 'id')
                ->createOptionForm([$name()])->createOptionUsing(fn (array $data) => SourceType::firstOrCreate(['name' => trim($data['name'])])->id),
            Select::make('tags')->multiple()->options(fn () => SourceTag::orderBy('name')->pluck('name', 'id'))
                ->createOptionForm([$name()])->createOptionUsing(fn (array $data) => SourceTag::firstOrCreate(['name' => trim($data['name'])])->id),
        ];
    }

    private function mergeTerms(string $kind): Action
    {
        $model = $kind === 'type' ? SourceType::class : SourceTag::class;
        $options = fn () => $model::orderBy('name')->pluck('name', 'id');

        return Action::make('merge'.ucfirst($kind))->label('Merge '.$kind.'s')->authorize(fn () => auth()->user()?->role === 'admin')
            ->schema([Select::make('from')->label('Replace')->options($options)->required(), Select::make('into')->label('Keep')->options($options)->required()->different('from')])
            ->action(function (array $data) use ($kind, $model) {
                abort_if($data['from'] == $data['into'], 422);
                DB::transaction(function () use ($data, $kind, $model) {
                    $terms = $model::whereKey([$data['from'], $data['into']])->orderBy('id')->lockForUpdate()->get();
                    abort_unless($terms->count() === 2, 409);
                    if ($kind === 'type') {
                        LibrarySource::where('source_type_id', $data['from'])->update(['source_type_id' => $data['into']]);
                    } else {
                        $bindings = DB::table('library_source_tag')->where('source_tag_id', $data['from'])->pluck('library_source_id');
                        foreach ($bindings as $id) {
                            DB::table('library_source_tag')->insertOrIgnore(['library_source_id' => $id, 'source_tag_id' => $data['into']]);
                        }
                    }
                    $model::destroy($data['from']);
                });
            });
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('submit')->label('Submit source')->schema([
            TextInput::make('name')->required()->maxLength(150), TextInput::make('url')->label('Website')->placeholder('https://example.com')->required()->rules(['url:https'])->maxLength(2048),
            TextInput::make('feed_url')->label('Proposed feed')->placeholder('https://example.com/feed.xml')->rules(['nullable', 'url:https'])->maxLength(2048), ...$this->taxonomy(),
        ])->action(function (array $data) {
            abort_unless(static::canAccess(), 403);
            DB::transaction(function () use ($data) {
                $slug = Str::slug($data['name']);
                validator(['slug' => $slug], ['slug' => 'required|unique:library_sources,slug'])->validate();
                $row = LibrarySource::create(['slug' => $slug, 'name' => $data['name'], 'source_type_id' => $data['source_type_id'], 'draft' => ['url' => $data['url'], 'feed_url' => $data['feed_url'] ?? null, 'adapter' => empty($data['feed_url']) ? 'html' : 'rss']]);
                $row->tags()->sync($data['tags'] ?? []);
            });
        }), $this->mergeTerms('type'), $this->mergeTerms('tag')];
    }

    public function table(Table $table): Table
    {
        $admin = fn () => auth()->user()?->canCertifySources() ?? false;

        return $table->query(LibrarySource::query()->with('type', 'tags'))->defaultSort('name')->columns([
            TextColumn::make('name')->searchable(), TextColumn::make('type.name')->label('Type'), TextColumn::make('tags.name')->badge(),
            TextColumn::make('status')->label('Draft review')->badge(), TextColumn::make('certified_at')->label('Certified')->dateTime()->placeholder('Awaiting certification'),
            TextColumn::make('feedback')->formatStateUsing(fn () => 'View feedback')->placeholder('—')
                ->color('primary')->disabledClick(fn (LibrarySource $record) => blank($record->feedback))
                ->action(Action::make('viewFeedback')
                    ->visible(fn (LibrarySource $record) => filled($record->feedback))
                    ->modalHeading(fn (LibrarySource $record) => 'Feedback for '.$record->name)
                    ->modalDescription(fn (LibrarySource $record) => $record->feedback)
                    ->modalWidth('2xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')),
            TextColumn::make('suspended')->formatStateUsing(fn ($state) => $state ? 'Suspended' : '—'), TextColumn::make('test_result.passed')->label('Latest test')->formatStateUsing(fn ($state) => $state ? 'Passed' : 'Failed')->placeholder('Untested'),
        ])->filters([SelectFilter::make('type')->relationship('type', 'name'), SelectFilter::make('tags')->multiple()->relationship('tags', 'name')])->recordActions([
            ActionGroup::make([Action::make('classify')->schema($this->taxonomy())->fillForm(fn (LibrarySource $record) => ['source_type_id' => $record->source_type_id, 'tags' => $record->tags->modelKeys()])->action(function (LibrarySource $record, array $data) {
                abort_unless(static::canAccess(), 403);
                DB::transaction(function () use ($record, $data) {
                    $record->update(['source_type_id' => $data['source_type_id']]);
                    $record->tags()->sync($data['tags'] ?? []);
                });
            }),
                Action::make('resubmit')->label('Revise submission')->visible(fn (LibrarySource $record) => $record->status === 'changes requested')
                    ->schema([TextInput::make('url')->label('Website')->required()->rules(['url:https']), TextInput::make('feed_url')->label('Feed')->rules(['nullable', 'url:https'])])
                    ->fillForm(fn (LibrarySource $record) => $record->draft)
                    ->action(function (LibrarySource $record, array $data) {
                        abort_unless(static::canAccess(), 403);
                        $updated = LibrarySource::whereKey($record)->where('status', 'changes requested')->update([
                            'draft' => json_encode(array_replace($record->draft, $data)), 'status' => 'submitted', 'test_result' => null,
                        ]);
                        abort_unless($updated, 409);
                    }),
                Action::make('configure')->authorize($admin)->schema([
                    Textarea::make('profile')->label('Collector settings (JSON)')->required()->rules(['json'])->rows(14)->helperText('Configure the source URL, adapter, feed or listings, selectors and fallback methods. Save and run a sample test before certification.'),
                ])->fillForm(fn (LibrarySource $record) => ['profile' => json_encode($record->draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)])
                    ->action(function (LibrarySource $record, array $data) {
                        $profile = json_decode($data['profile'], true);
                        validator(['profile' => $profile], ['profile' => 'required|array'])->validate();
                        $record->update(['draft' => app(SourceLibrary::class)->profile($profile), 'status' => 'submitted', 'feedback' => null, 'test_result' => null]);
                    }),
                Action::make('test')->label('Test sample')->authorize($admin)->action(fn (LibrarySource $record) => app(SourceLibrary::class)->test($record, auth()->user())),
                Action::make('inspect')->label('Inspect sample')->visible(fn (LibrarySource $record) => $record->test_result !== null)->modalContent(fn (LibrarySource $record) => view('filament.partials.library-sample', ['item' => $record]))->modalSubmitAction(false),
                Action::make('certify')->authorize($admin)->visible(fn (LibrarySource $record) => ($record->test_result['passed'] ?? false) && $record->status === 'submitted')
                    ->modalContent(fn (LibrarySource $record) => view('filament.partials.library-sample', ['item' => $record]))
                    ->schema([Hidden::make('version'), Checkbox::make('inspected')->label('I have inspected this extraction and certify this collector.')->accepted()])
                    ->fillForm(fn (LibrarySource $record) => ['version' => $record->test_result['hash'] ?? null])->action(fn (LibrarySource $record, array $data) => app(SourceLibrary::class)->certify($record, auth()->user(), $data['version'])),
                Action::make('return')->label('Request changes')->authorize($admin)->schema([Textarea::make('feedback')->required()])->action(fn (LibrarySource $record, array $data) => $record->update(['feedback' => $data['feedback'], 'status' => 'changes requested', 'test_result' => null])),
                Action::make('assign')->label('Use in project')->authorize($admin)->visible(fn (LibrarySource $record) => $record->certified !== null && ! $record->suspended)
                    ->schema([Select::make('project')->options(fn () => auth()->user()->visibleProjects()->pluck('name', 'id'))->required()])
                    ->action(fn (LibrarySource $record, array $data) => app(SourceLibrary::class)->attach($record, Project::findOrFail($data['project']), auth()->user())),
                Action::make('suspend')->label(fn (LibrarySource $record) => $record->suspended ? 'Lift suspension' : 'Suspend globally')->authorize(fn () => auth()->user()?->role === 'admin')->requiresConfirmation()->action(function (LibrarySource $record) {
                    DB::transaction(function () use ($record) {
                        $row = LibrarySource::lockForUpdate()->findOrFail($record->id);
                        $row->update(['suspended' => ! $row->suspended]);
                        if ($row->suspended) {
                            Source::whereLibrarySourceId($row->id)->update(['is_enabled' => false]);
                        }
                    });
                }),
            ])->label('Manage source')->button(),
        ]);
    }
}
