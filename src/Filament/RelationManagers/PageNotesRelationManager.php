<?php

declare(strict_types=1);

namespace Capell\Notes\Filament\RelationManagers;

use Capell\Admin\Filament\Resources\Pages\Pages\EditPage;
use Capell\Notes\Actions\BuildSubjectNotesAction;
use Capell\Notes\Actions\CreateNoteAction;
use Capell\Notes\Enums\NoteStatus;
use Capell\Notes\Filament\Extenders\Page\CreateNoteResourceHeaderActionExtender;
use Capell\Notes\Models\Note;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Gate;
use Override;

/** The notes of one page, as far as this person may read them. */
final class PageNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return (string) __('capell-notes::note.inbox_title');
    }

    /** Other edit screens that take notes keep Add note among their header actions. */
    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass === EditPage::class
            && CreateNoteAction::canCreateForSubject($ownerRecord)
            && Gate::allows('update', $ownerRecord);
    }

    /** @return MorphMany<Note, Model> */
    #[Override]
    public function getRelationship(): MorphMany
    {
        return $this->getOwnerRecord()->morphMany(Note::class, 'subject');
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->heading(__('capell-notes::note.inbox_title'))
            ->modifyQueryUsing(function (Builder $query): void {
                $user = auth()->user();

                /** @var Builder<Note> $query */
                $user instanceof Model
                    ? BuildSubjectNotesAction::readableBy($query, $user)->with(['author', 'subject'])->latest('updated_at')->latest('id')
                    : $query->whereRaw('1 = 0');
            })
            ->columns([
                TextColumn::make('body')
                    ->label(__('capell-notes::note.fields.body'))
                    ->wrap(),
                TextColumn::make('author')
                    ->label(__('capell-notes::note.labels.author'))
                    ->state(static fn (Note $record): string => self::nameOf($record->author)),
                TextColumn::make('status')
                    ->label(__('capell-notes::note.filters.status'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static fn (NoteStatus $state): string => (string) __('capell-notes::note.status.' . $state->value)),
                TextColumn::make('updated_at')
                    ->label(__('capell-notes::note.labels.updated'))
                    ->since(),
            ])
            ->headerActions(array_map(
                fn (Action $action): Action => $action->record($this->getOwnerRecord())->size('sm'),
                resolve(CreateNoteResourceHeaderActionExtender::class)->actions(),
            ))
            ->emptyStateHeading(__('capell-notes::note.no_page_notes'))
            ->emptyStateIcon('heroicon-o-chat-bubble-left-ellipsis')
            ->paginated([10, 25]);
    }

    private static function nameOf(?Model $person): string
    {
        $name = $person?->getAttribute('name');

        return is_string($name) && $name !== '' ? $name : (string) __('capell-notes::note.labels.unknown_user');
    }
}
