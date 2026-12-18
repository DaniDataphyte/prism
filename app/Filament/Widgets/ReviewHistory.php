<?php

namespace App\Filament\Widgets;

use App\Models\Entry;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;

class ReviewHistory extends Widget
{
    #[Locked]
    public int $entryId;

    protected string $view = 'filament.widgets.review-history';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $entry = Entry::where('project_id', Filament::getTenant()->id)->findOrFail($this->entryId);

        return ['events' => $entry->events()->limit(20)->get()];
    }
}
