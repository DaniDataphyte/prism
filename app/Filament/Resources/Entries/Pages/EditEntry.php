<?php

namespace App\Filament\Resources\Entries\Pages;

use App\Filament\Actions\ReviewEvidence;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Widgets\ReviewHistory;
use App\Models\Entry;
use App\Services\ReviewService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditEntry extends EditRecord
{
    protected static string $resource = EntryResource::class;

    public function getTitle(): string
    {
        return 'Review entry';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assessmentNotes')->label('AI assessment notes')
                ->visible(fn () => $this->record->project->slug === 'security-observatory' && filled($this->record->ai_assessment))
                ->modalContent(fn () => view('filament.partials.observatory-ai-notes', ['assessment' => $this->record->ai_assessment]))
                ->modalSubmitAction(false),
            ReviewEvidence::edit($this->record),
            Action::make('source')->label('Open original')->link()->color('gray')->icon('heroicon-o-arrow-top-right-on-square')->url(fn () => $this->record->source_url)->openUrlInNewTab(),
            Action::make('approve')->authorize(fn () => auth()->user()->can('project-publish'))->visible(fn () => ! $this->record->primary_entry_id || ($this->record->project->reporting['unit'] ?? 'article') === 'article')->label('Approve & publish')->icon('heroicon-o-check')->extraAttributes(['class' => 'prism-review-approve'])->color('success')->requiresConfirmation()->modalDescription('Publish the saved editorial entry to CSV and API consumers.')->schema(fn () => ReviewEvidence::publication($this->record))->action(function (array $data) {
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                $this->record = $this->withFormErrors(fn () => app(ReviewService::class)->act($this->record, auth()->user(), $this->record->lock_version, 'approved', decisions: $data['decisions'] ?? []));
                $this->fillForm();
                Notification::make()->success()->title('Entry approved and published')->send();
            }),
            Action::make('splitIncident')->label('Add incident from this report')->outlined()->color('gray')
                ->visible(fn () => ($this->record->project->reporting['unit'] ?? '') === 'incident')
                ->requiresConfirmation()->modalDescription('Open a separate draft from the original article. Save changes to this entry first.')
                ->action(function () {
                    $entry = app(ReviewService::class)->additionalIncident($this->record, auth()->user());

                    return redirect(EntryResource::getUrl('edit', ['record' => $entry]));
                }),
            Action::make('confirmOutsideScope')->label('Confirm outside scope')->color('warning')
                ->visible(fn () => $this->record->status === 'pending' && ($this->record->incident_assessment['scope'] ?? null) === 'Outside scope')
                ->action(function () {
                    $this->record = $this->withFormErrors(fn () => app(ReviewService::class)->act(
                        $this->record, auth()->user(), (int) $this->data['lock_version'], 'rejected',
                        notes: $this->record->incident_assessment['reason']
                    ));
                    $this->fillForm();
                    Notification::make()->success()->title('Marked outside scope')->send();
                }),
            Action::make('reject')->icon('heroicon-o-x-mark')->extraAttributes(['class' => 'prism-review-reject'])->color('danger')->schema([Textarea::make('notes')->label('Reason')->required()])->action(function (array $data) {
                $this->record = app(ReviewService::class)->act($this->record, auth()->user(), (int) $this->data['lock_version'], 'rejected', notes: $data['notes']);
                $this->fillForm();
                Notification::make()->success()->title('Entry rejected')->body('Any previously approved version remains live. Use Withdraw to remove it.')->send();
            }),
            Action::make('withdraw')->authorize(fn () => auth()->user()->can('project-publish'))->label('Withdraw live version')->outlined()->color('danger')->visible(fn () => $this->record->published_payload !== null)->requiresConfirmation()->action(function () {
                $this->record = app(ReviewService::class)->act($this->record, auth()->user(), (int) $this->data['lock_version'], 'withdrawn');
                $this->fillForm();
                Notification::make()->success()->title('Removed from CSV and API')->send();
            }),
            Action::make('next')->label('Next pending entry')->link()->icon('heroicon-o-arrow-right')->iconPosition('after')->url(function () {
                $id = Entry::where('project_id', $this->record->project_id)->where('status', 'pending')->where('id', '>', $this->record->id)->orderBy('id')->value('id');

                return $id ? EntryResource::getUrl('edit', ['record' => $id]) : EntryResource::getUrl();
            }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $updated = $this->withFormErrors(fn () => app(ReviewService::class)->act($record, auth()->user(), (int) $data['lock_version'], 'saved', $data['working_payload'], $data['review_notes'] ?? null));
        $record->setRawAttributes($updated->getAttributes(), true);
        $this->data['lock_version'] = $updated->lock_version;

        return $record;
    }

    private function withFormErrors(\Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[str_starts_with($field, 'data.') ? $field : 'data.working_payload.'.$field] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
    }

    public function getSubheading(): ?string
    {
        return $this->record->project->name.' · '.$this->record->source->name.($this->record->published_payload ? ' · An approved version is currently live.' : ' · Not yet published.');
    }

    protected function getFooterWidgets(): array
    {
        return [ReviewHistory::make(['entryId' => $this->record->id])];
    }
}
