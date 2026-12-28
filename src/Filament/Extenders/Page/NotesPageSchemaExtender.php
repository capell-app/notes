<?php

declare(strict_types=1);

namespace Capell\Notes\Filament\Extenders\Page;

use Capell\Admin\Support\Schemas\AbstractPageSchemaExtender;
use Capell\Notes\Filament\RelationManagers\PageNotesRelationManager;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Lists a page's notes below its form, with Add note beside them. */
final class NotesPageSchemaExtender extends AbstractPageSchemaExtender
{
    #[Override]
    public function extendRelationManagers(Model $record, array $relationManagers): array
    {
        return [...$relationManagers, PageNotesRelationManager::class];
    }
}
