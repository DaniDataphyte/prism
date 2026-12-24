<?php

namespace App\Filament\Pages;

use App\Models\ProjectReport;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ProjectReports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Project reports';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.access-table';

    public function table(Table $table): Table
    {
        return $table->query(ProjectReport::where('project_id', Filament::getTenant()->id)->with('author'))->defaultSort('id', 'desc')
            ->columns([TextColumn::make('title')->searchable()->wrap(), TextColumn::make('author.name'), TextColumn::make('created_at')->dateTime()])
            ->headerActions([Action::make('report')->label('Write report')->authorize(fn () => auth()->user()->can('project-report'))
                ->schema([TextInput::make('title')->required()->maxLength(255), Textarea::make('findings')->required()->maxLength(12000)->rows(8)])
                ->action(fn (array $data) => ProjectReport::create(['project_id' => Filament::getTenant()->id, 'user_id' => auth()->id(), 'title' => $data['title'], 'findings' => $data['findings']]))])
            ->recordActions([Action::make('read')->label('Read report')->modalHeading(fn (ProjectReport $record) => $record->title)
                ->modalDescription(fn (ProjectReport $record) => $record->findings)->modalSubmitAction(false)]);
    }
}
