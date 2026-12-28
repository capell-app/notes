<?php

declare(strict_types=1);

use Capell\Admin\Filament\Resources\Pages\Pages\EditPage;
use Capell\Core\Models\Page;
use Capell\Notes\Enums\NoteVisibility;
use Capell\Notes\Filament\RelationManagers\PageNotesRelationManager;
use Capell\Notes\Models\Note;
use Capell\Notes\Support\NotesManager;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

require_once dirname(__DIR__, 2) . '/NotesTestCase.php';

beforeEach(function (): void {
    resolve(NotesManager::class)->registerSubject(Page::class);
});

it('lists the notes of this page alone, without private notes the reader has no part in', function (): void {
    Gate::before(static fn (): bool => true);
    $page = Page::factory()->create();
    $reader = User::factory()->create();
    $mine = Note::factory()->private()->for($reader, 'author')->for($page, 'subject')->create(['body' => 'My private note.']);
    $shared = Note::factory()->for($page, 'subject')->create(['body' => 'A note for every editor.', 'visibility' => NoteVisibility::RecordEditors]);
    $foreign = Note::factory()->private()->for($page, 'subject')->create(['body' => 'A private note of somebody else.']);
    $elsewhere = Note::factory()->for(Page::factory()->create(), 'subject')->create(['body' => 'A note on another page.', 'visibility' => NoteVisibility::RecordEditors]);
    test()->actingAs($reader);

    Livewire::test(PageNotesRelationManager::class, ['ownerRecord' => $page, 'pageClass' => EditPage::class])
        ->assertCanSeeTableRecords([$mine, $shared])
        ->assertCanNotSeeTableRecords([$foreign, $elsewhere])
        ->assertSee('A note for every editor.');
});

it('adds a note to the page from its list of notes', function (): void {
    Gate::before(static fn (): bool => true);
    $page = Page::factory()->create();
    $author = User::factory()->create();
    test()->actingAs($author);

    Livewire::test(PageNotesRelationManager::class, ['ownerRecord' => $page, 'pageClass' => EditPage::class])
        ->callTableAction('createNote', data: ['body' => 'Please check the prices.', 'visibility' => NoteVisibility::RecordEditors->value])
        ->assertHasNoTableActionErrors()
        ->assertSee('Please check the prices.');

    $note = Note::query()->sole();
    expect($note->subject?->is($page))->toBeTrue()
        ->and($note->author?->is($author))->toBeTrue();
});

it('shows a page\'s notes only to someone who may edit the page, and only on the page form', function (): void {
    $page = Page::factory()->create();
    $editor = User::factory()->create();
    $reader = User::factory()->create();
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? $user->is($editor) : null);

    test()->actingAs($editor);
    expect(PageNotesRelationManager::canViewForRecord($page, EditPage::class))->toBeTrue()
        ->and(PageNotesRelationManager::canViewForRecord($page, 'App\\Another\\EditScreen'))->toBeFalse();

    test()->actingAs($reader);
    expect(PageNotesRelationManager::canViewForRecord($page, EditPage::class))->toBeFalse();
});
