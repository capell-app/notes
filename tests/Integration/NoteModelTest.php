<?php

declare(strict_types=1);

use Capell\Core\Actions\DeleteSiteAction;
use Capell\Core\Actions\RestoreSiteAction;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Notes\Actions\BuildSubjectNotesAction;
use Capell\Notes\Enums\NoteReminderRecurrence;
use Capell\Notes\Enums\NoteStatus;
use Capell\Notes\Enums\NoteVisibility;
use Capell\Notes\Models\Note;
use Capell\Notes\Models\NoteAssignment;
use Capell\Notes\Models\NoteMention;
use Capell\Notes\Models\NoteReminder;
use Capell\Notes\Notifications\NoteAttentionNotification;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/../NotesTestCase.php';

it('casts note enums and immutable dates', function (): void {
    $note = Note::factory()->create([
        'status' => NoteStatus::Resolved,
        'visibility' => NoteVisibility::Private,
        'resolved_at' => now(),
        'archived_at' => now(),
    ]);

    expect($note->refresh()->status)->toBe(NoteStatus::Resolved)
        ->and($note->visibility)->toBe(NoteVisibility::Private)
        ->and($note->resolved_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($note->archived_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('creates note relationships through factories', function (): void {
    $subject = User::factory()->create();
    $author = User::factory()->create();
    $assignee = User::factory()->create();
    $assignedBy = User::factory()->create();
    $mentioned = User::factory()->create();
    $mentionedBy = User::factory()->create();

    $note = Note::factory()->create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->getKey(),
        'author_type' => $author->getMorphClass(),
        'author_id' => $author->getKey(),
    ]);

    $assignment = NoteAssignment::factory()->completed()->create([
        'note_id' => $note->id,
        'assignee_type' => $assignee->getMorphClass(),
        'assignee_id' => $assignee->getKey(),
        'assigned_by_type' => $assignedBy->getMorphClass(),
        'assigned_by_id' => $assignedBy->getKey(),
    ]);

    $mention = NoteMention::factory()->read()->create([
        'note_id' => $note->id,
        'mentioned_type' => $mentioned->getMorphClass(),
        'mentioned_id' => $mentioned->getKey(),
        'mentioned_by_type' => $mentionedBy->getMorphClass(),
        'mentioned_by_id' => $mentionedBy->getKey(),
    ]);

    $reminder = NoteReminder::factory()
        ->recurring(NoteReminderRecurrence::Weekly)
        ->create(['note_id' => $note->id]);

    expect($note->refresh()->subject->is($subject))->toBeTrue()
        ->and($note->author->is($author))->toBeTrue()
        ->and($note->assignments)->toHaveCount(1)
        ->and($note->mentions)->toHaveCount(1)
        ->and($note->reminder->is($reminder))->toBeTrue()
        ->and($assignment->refresh()->note->is($note))->toBeTrue()
        ->and($assignment->assignee->is($assignee))->toBeTrue()
        ->and($assignment->assignedBy->is($assignedBy))->toBeTrue()
        ->and($assignment->completed_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($mention->refresh()->note->is($note))->toBeTrue()
        ->and($mention->mentioned->is($mentioned))->toBeTrue()
        ->and($mention->mentionedBy->is($mentionedBy))->toBeTrue()
        ->and($mention->read_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($reminder->refresh()->note->is($note))->toBeTrue()
        ->and($reminder->recurrence)->toBe(NoteReminderRecurrence::Weekly)
        ->and($reminder->due_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($reminder->next_due_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('encrypts note bodies and keeps queued attention notifications opaque', function (): void {
    $note = Note::factory()->create(['body' => 'internal-note-secret']);
    $rawBody = DB::table('notes')->where('id', $note->getKey())->value('body');

    expect($rawBody)->toBeString()
        ->not->toContain('internal-note-secret')
        ->and($note->refresh()->body)->toBe('internal-note-secret')
        ->and(serialize(new NoteAttentionNotification($note, 'mentioned')))
        ->not->toContain('internal-note-secret');
});

it("keeps a user's notes, assignments and mentions when another listener refuses the delete", function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $written = Note::factory()->create(['author_type' => $user->getMorphClass(), 'author_id' => $user->getKey()]);
    $about = Note::factory()->create(['subject_type' => $user->getMorphClass(), 'subject_id' => $user->getKey()]);
    $assignment = NoteAssignment::factory()->create(['note_id' => $about->id, 'assignee_type' => $user->getMorphClass(), 'assignee_id' => $user->getKey()]);
    $mention = NoteMention::factory()->create(['note_id' => $about->id, 'mentioned_type' => $user->getMorphClass(), 'mentioned_id' => $user->getKey()]);

    // The Admin package's last-super-admin guard is a deleting listener registered after Notes' own.
    User::deleting(static fn (User $deleting): bool => $deleting->getKey() !== $user->getKey());

    expect($user->delete())->toBeFalse()
        ->and(User::query()->whereKey($user->getKey())->exists())->toBeTrue()
        ->and(Note::query()->whereKey([$written->id, $about->id])->count())->toBe(2)
        ->and(NoteAssignment::query()->whereKey($assignment->id)->exists())->toBeTrue()
        ->and(NoteMention::query()->whereKey($mention->id)->exists())->toBeTrue();

    expect($other->delete())->toBeTrue();
});

it('keeps the notes of somebody who left, with their name, and takes them out of the rest', function (): void {
    $user = User::factory()->create(['name' => 'Anna Meyer']);
    $colleague = User::factory()->create();
    $by = ['author_type' => $user->getMorphClass(), 'author_id' => $user->getKey()];
    $written = Note::factory()->create($by);
    $changed = $written->updated_at;
    $shared = Note::factory()->create([...$by, 'visibility' => NoteVisibility::Private]);
    NoteMention::factory()->create(['note_id' => $shared->id, 'mentioned_type' => $colleague->getMorphClass(), 'mentioned_id' => $colleague->getKey()]);
    $onlyTheirs = Note::factory()->create([...$by, 'visibility' => NoteVisibility::Private]);
    $about = Note::factory()->create(['subject_type' => $user->getMorphClass(), 'subject_id' => $user->getKey()]);
    $assignment = NoteAssignment::factory()->create(['note_id' => $about->id, 'assignee_type' => $user->getMorphClass(), 'assignee_id' => $user->getKey()]);

    $this->travel(5)->minutes();

    expect($user->delete())->toBeTrue()
        ->and($written->refresh()->authorName())->toBe('Anna Meyer')
        ->and($written->updated_at)->toEqual($changed)
        ->and($shared->refresh()->authorName())->toBe('Anna Meyer')
        ->and(Note::query()->whereKey([$onlyTheirs->id, $about->id])->count())->toBe(0)
        ->and(NoteAssignment::query()->whereKey($assignment->id)->exists())->toBeFalse();
});

it('keeps the notes of a page in the bin, and removes them once the page is deleted for good', function (): void {
    $page = Page::factory()->create();
    $note = Note::factory()->create(['subject_type' => $page->getMorphClass(), 'subject_id' => $page->getKey()]);
    $assignment = NoteAssignment::factory()->create(['note_id' => $note->id]);

    $page->delete();

    expect(Note::query()->whereKey($note->id)->exists())->toBeTrue()
        ->and(NoteAssignment::query()->whereKey($assignment->id)->exists())->toBeTrue();

    $page->forceDelete();

    expect(Note::query()->whereKey($note->id)->exists())->toBeFalse()
        ->and(NoteAssignment::query()->whereKey($assignment->id)->exists())->toBeFalse();
});

it('shows the notes of a page and of the pages beneath it again once they are restored', function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? true : null);
    [$parent, $child, $note, $noteBeneath] = pageWithNotesAndOneBeneath(Site::factory()->create());
    $reader = User::factory()->create();

    $parent->delete();

    expect($child->refresh()->trashed())->toBeTrue();

    $parent->restore();

    expect(BuildSubjectNotesAction::run($parent->refresh(), $reader)->modelKeys())->toBe([$note->id])
        ->and(BuildSubjectNotesAction::run($child->refresh(), $reader)->modelKeys())->toBe([$noteBeneath->id]);
});

it("keeps the notes of a site's pages while the site is in the bin, and removes them once it is deleted for good", function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? true : null);
    [$site, $otherSite] = Site::factory()->count(2)->create()->all();
    [$parent, , $note, $noteBeneath] = pageWithNotesAndOneBeneath($site);
    [, , $elsewhere, $elsewhereBeneath] = pageWithNotesAndOneBeneath($otherSite);
    $inTheBinBefore = Page::factory()->site($site)->create();
    $noteInTheBinBefore = Note::factory()->create(['subject_type' => $inTheBinBefore->getMorphClass(), 'subject_id' => $inTheBinBefore->getKey()]);
    $inTheBinBefore->delete();
    $ofThisSite = [$note->id, $noteBeneath->id, $noteInTheBinBefore->id];

    DeleteSiteAction::run($site);

    expect($parent->refresh()->trashed())->toBeTrue()
        ->and(Note::query()->whereKey($ofThisSite)->count())->toBe(3);

    RestoreSiteAction::run($site);

    expect($parent->refresh()->trashed())->toBeFalse()
        ->and(BuildSubjectNotesAction::run($parent, User::factory()->create())->modelKeys())->toBe([$note->id]);

    DeleteSiteAction::run($site->refresh());
    $site->refresh()->forceDelete();

    expect(Site::withTrashed()->whereKey($site->getKey())->exists())->toBeFalse()
        ->and(Note::query()->pluck('id')->all())->toEqualCanonicalizing([$elsewhere->id, $elsewhereBeneath->id]);
});

/** @return array{Page, Page, Note, Note} a page, one beneath it, and a note for every editor on each */
function pageWithNotesAndOneBeneath(Site $site): array
{
    $parent = Page::factory()->site($site)->create();
    $child = Page::factory()->site($site)->create(['parent_id' => $parent->getKey()]);
    $noteOn = static fn (Page $page): Note => Note::factory()->create(['subject_type' => $page->getMorphClass(), 'subject_id' => $page->getKey(), 'visibility' => NoteVisibility::RecordEditors]);

    return [$parent, $child, $noteOn($parent), $noteOn($child)];
}
