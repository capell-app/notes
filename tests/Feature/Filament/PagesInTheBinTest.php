<?php

declare(strict_types=1);

use Capell\Admin\Filament\Resources\Pages\Pages\ListPages;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Notes\Models\Note;
use Capell\Notes\Support\NotesManager;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

require_once dirname(__DIR__, 2) . '/NotesTestCase.php';

uses(CreatesAdminUser::class);

it('keeps the notes of several pages that go into the bin and come back together, until they are deleted for good', function (): void {
    resolve(NotesManager::class)->registerSubject(Page::class);
    test()->actingAsAdmin();
    $pages = Page::factory()->site(Site::factory()->create())->count(3)->create();
    $notes = $pages->map(static fn (Page $page): int => Note::factory()->for($page, 'subject')->create()->id)->all();
    $chosen = $pages->take(2);

    Livewire::test(ListPages::class)->callTableBulkAction('delete', $chosen);

    expect(Page::onlyTrashed()->count())->toBe(2)
        ->and(Note::query()->pluck('id')->all())->toEqualCanonicalizing($notes);

    Livewire::test(ListPages::class)->filterTable('trashed', false)->callTableBulkAction('restore', $chosen);

    expect(Page::onlyTrashed()->count())->toBe(0)
        ->and(Note::query()->pluck('id')->all())->toEqualCanonicalizing($notes);

    Livewire::test(ListPages::class)->callTableBulkAction('delete', $chosen);
    Livewire::test(ListPages::class)->filterTable('trashed', false)->callTableBulkAction('forceDelete', $chosen);

    expect(Page::withTrashed()->pluck('id')->all())->toBe([$pages->last()?->getKey()])
        ->and(Note::query()->pluck('id')->all())->toBe([$notes[2]]);
});
