<?php

declare(strict_types=1);

use Capell\Notes\Actions\AssignNoteUsersAction;
use Capell\Notes\Actions\BuildSubjectNotesAction;
use Capell\Notes\Actions\BuildUserAttentionCountsAction;
use Capell\Notes\Actions\BuildUserInboxNotesAction;
use Capell\Notes\Actions\CompleteNoteAssignmentAction;
use Capell\Notes\Actions\MarkNoteMentionsReadAction;
use Capell\Notes\Actions\MentionNoteUsersAction;
use Capell\Notes\Actions\ResolveNoteParticipantsAction;
use Capell\Notes\Enums\NoteStatus;
use Capell\Notes\Models\Note;
use Capell\Notes\Models\NoteReminder;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

require_once dirname(__DIR__, 2) . '/NotesTestCase.php';

it('lists relevant inbox notes without leaking private notes for other participants', function (): void {
    Gate::before(static fn (): bool => true);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $assignedNote = Note::factory()->create(['body' => 'Assigned to current user']);
    $mentionedNote = Note::factory()->create(['body' => 'Mentioned current user']);
    $authoredPrivateNote = Note::factory()->private()->create([
        'author_type' => $user->getMorphClass(),
        'author_id' => $user->getKey(),
        'body' => 'Authored private note',
    ]);
    $completedAssignedNote = Note::factory()->create(['body' => 'Completed assignment']);
    $otherPrivateNote = Note::factory()->private()->create(['body' => 'Other private note']);

    AssignNoteUsersAction::run($assignedNote, [$user], assignedBy: $user);
    MentionNoteUsersAction::run($mentionedNote, [$user], mentionedBy: $user);
    AssignNoteUsersAction::run($completedAssignedNote, [$user], assignedBy: $user);
    CompleteNoteAssignmentAction::run($completedAssignedNote, $user);
    AssignNoteUsersAction::run($otherPrivateNote, [$otherUser], assignedBy: $user);

    $notes = BuildUserInboxNotesAction::run($user);

    expect($notes->pluck('id')->all())->toContain($assignedNote->getKey(), $mentionedNote->getKey(), $authoredPrivateNote->getKey())
        ->not->toContain($completedAssignedNote->getKey())->not->toContain($otherPrivateNote->getKey());
});

it('filters inbox notes by status', function (): void {
    Gate::before(static fn (): bool => true);

    $user = User::factory()->create();
    $openNote = Note::factory()->create(['body' => 'Open note']);
    $resolvedNote = Note::factory()->resolved()->create(['body' => 'Resolved note']);

    AssignNoteUsersAction::run($openNote, [$user], assignedBy: $user);
    MentionNoteUsersAction::run($resolvedNote, [$user], mentionedBy: $user);

    $openNotes = BuildUserInboxNotesAction::run($user, NoteStatus::Open);
    $resolvedNotes = BuildUserInboxNotesAction::run($user, NoteStatus::Resolved);

    expect($openNotes->pluck('id')->all())->toBe([$openNote->getKey()])
        ->and($resolvedNotes->pluck('id')->all())->toBe([$resolvedNote->getKey()]);
});

it('marks only displayed note mentions read for the current user', function (): void {
    Gate::before(static fn (): bool => true);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $displayedNote = Note::factory()->create();
    $undisplayedNote = Note::factory()->create();

    MentionNoteUsersAction::run($displayedNote, [$user, $otherUser], mentionedBy: $user);
    MentionNoteUsersAction::run($undisplayedNote, [$user], mentionedBy: $user);

    $updated = MarkNoteMentionsReadAction::run($user, [$displayedNote]);

    expect($updated)->toBe(1)
        ->and($displayedNote->mentions()->whereMorphedTo('mentioned', $user)->first()->read_at)->not->toBeNull()
        ->and($displayedNote->mentions()->whereMorphedTo('mentioned', $otherUser)->first()->read_at)->toBeNull()
        ->and($undisplayedNote->mentions()->whereMorphedTo('mentioned', $user)->first()->read_at)->toBeNull();
});

it('does not expose cross-tenant participants or notes through tampered IDs', function (): void {
    $subject = User::factory()->create();
    $authorizedParticipant = $subject;
    $crossTenantParticipant = User::factory()->create();
    $note = Note::factory()->create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->getKey(),
        'author_type' => $subject->getMorphClass(),
        'author_id' => $subject->getKey(),
    ]);

    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? $user->is($subject) : null);

    $participants = ResolveNoteParticipantsAction::run($subject, $subject, [
        $authorizedParticipant->getKey(),
        $crossTenantParticipant->getKey(),
    ]);

    expect(array_map(noteModelKey(...), $participants))->toBe([$authorizedParticipant->getKey()])
        ->and(function () use ($note, $crossTenantParticipant, $subject): void {
            AssignNoteUsersAction::run($note, [$crossTenantParticipant], assignedBy: $subject);
        })->toThrow(AuthorizationException::class)
        ->and(BuildUserInboxNotesAction::run($crossTenantParticipant))->toBeEmpty();
});

it('requires the requesting actor to access the subject before resolving participants', function (): void {
    $subject = User::factory()->create();
    $authorizedParticipant = $subject;
    $unauthorizedActor = User::factory()->create();

    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? $user->is($subject) : null);

    expect(fn (): mixed => ResolveNoteParticipantsAction::run(
        $subject,
        $unauthorizedActor,
        [$authorizedParticipant->getKey()],
    ))->toThrow(AuthorizationException::class);
});

it('uses subject access for participant search results', function (): void {
    $subject = User::factory()->create(['name' => 'Allowed Editor']);
    User::factory()->create(['name' => 'Foreign Editor']);

    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? $user->is($subject) : null);

    $participants = ResolveNoteParticipantsAction::run($subject, $subject, search: 'Editor');

    expect(array_map(noteModelKey(...), $participants))
        ->toBe([$subject->getKey()]);
});

it('hides authored private notes after the author loses subject access', function (): void {
    $subject = User::factory()->create();
    $author = User::factory()->create();
    $access = new class
    {
        public bool $allowed = true;
    };
    $note = Note::factory()->private()->create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->getKey(),
        'author_type' => $author->getMorphClass(),
        'author_id' => $author->getKey(),
    ]);

    Gate::before(static function (User $user, string $ability) use ($access, $author, $subject): ?bool {
        if ($ability !== 'update') {
            return null;
        }

        return $user->is($subject) || ($user->is($author) && $access->allowed);
    });
    Gate::define('update', static fn (User $user, User $noteSubject): bool => $user->is($subject) || ($user->is($author) && $noteSubject->is($subject) && $access->allowed));

    expect(BuildUserInboxNotesAction::run($author)->modelKeys())->toBe([$note->getKey()]);

    $access->allowed = false;

    expect(BuildUserInboxNotesAction::run($author))->toBeEmpty();
});

function noteModelKey(Model $model): int|string
{
    $key = $model->getKey();

    if (! is_int($key) && ! is_string($key)) {
        throw new LogicException('Expected an integer or string model key.');
    }

    return $key;
}

it('reconciles authorised attention filters with counts over the complete assignment history', function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? true : null);
    $this->freezeTime();
    $user = User::factory()->create();
    $assigned = Note::factory()->count(30)->create();
    foreach ($assigned as $note) {
        AssignNoteUsersAction::run($note, [$user], assignedBy: $user);
    }

    $today = $assigned->firstOrFail();
    $overdue = $assigned->last();
    NoteReminder::factory()->for($today)->create(['due_at' => today()->addHour(), 'next_due_at' => null]);
    NoteReminder::factory()->for($overdue)->create(['due_at' => today()->subDay(), 'next_due_at' => null]);
    $mentioned = Note::factory()->create();
    MentionNoteUsersAction::run($mentioned, [$user], mentionedBy: $user);
    $counts = BuildUserAttentionCountsAction::run($user);
    expect(BuildUserInboxNotesAction::run($user, limit: 100, attention: 'assigned'))->toHaveCount($counts->assigned)
        ->and(BuildUserInboxNotesAction::run($user, attention: 'dueToday')->modelKeys())->toBe([$today->id])
        ->and(BuildUserInboxNotesAction::run($user, attention: 'overdue')->modelKeys())->toBe([$overdue->id])
        ->and(BuildUserInboxNotesAction::run($user, attention: 'mentions'))->toHaveCount($counts->mentions)
        ->and($counts->dueToday)->toBe(1)->and($counts->overdue)->toBe(1);
});

it('fills a subject note slice after excluding private notes for other participants', function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? true : null);
    $subject = User::factory()->create();
    $user = User::factory()->create();
    $visible = Note::factory()->count(2)->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id]);
    Note::factory()->private()->count(4)->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id]);
    expect(BuildSubjectNotesAction::run($subject, $user, limit: 2)->modelKeys())->toEqualCanonicalizing($visible->modelKeys());
});

it('reads one page of subject notes when many newer private notes belong to other people', function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? true : null);
    $subject = User::factory()->create();
    $user = User::factory()->create();
    $visible = Note::factory()->count(2)->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id, 'updated_at' => now()->subYear()]);
    Note::factory()->private()->count(120)->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id]);
    DB::enableQueryLog();

    $notes = BuildSubjectNotesAction::run($subject, $user, limit: 2);

    $table = (new Note)->getTable();
    $noteReads = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with((string) $query['query'], sprintf('select * from "%s" where', $table)));

    expect($notes->modelKeys())->toEqualCanonicalizing($visible->modelKeys())
        ->and($noteReads)->toHaveCount(1);
});

it('returns no subject notes when the user cannot update the subject', function (): void {
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update' ? false : null);
    $subject = User::factory()->create();
    Note::factory()->create(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id]);

    expect(BuildSubjectNotesAction::run($subject, User::factory()->create()))->toBeEmpty();
});

it('fills participant search results from permitted editors beyond denied candidates', function (): void {
    $actor = User::factory()->create(['name' => 'Actor']);
    User::factory()->count(4)->create(['name' => 'Candidate from another site']);
    $permitted = User::factory()->count(2)->create(['name' => 'Candidate on this site']);
    Gate::before(static fn (User $user, string $ability): ?bool => $ability === 'update'
        ? ($user->is($actor) || $permitted->contains(fn (User $candidate): bool => $candidate->is($user))) : null);
    expect(array_map(noteModelKey(...), ResolveNoteParticipantsAction::run($actor, $actor, search: 'Candidate', limit: 2)))
        ->toEqualCanonicalizing($permitted->modelKeys());
});
