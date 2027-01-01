<?php

declare(strict_types=1);

namespace Capell\Notes\Support;

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Notes\Actions\KeepAuthorNameOnNotesAction;
use Capell\Notes\Actions\PruneNotesForDeletedParticipantAction;
use Capell\Notes\Actions\PruneNotesForDeletedSubjectAction;
use Capell\Notes\Models\Note;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use WeakMap;

final class NotesManager
{
    /** @var array<class-string<Model>, list<class-string>> */
    private array $subjectClasses = [];

    /** @var array<class-string<Model>, true> */
    private array $participantClasses = [];

    /** @var array<class-string<Model>, true> */
    private array $observedSubjectClasses = [];

    /** @var array<class-string<Model>, true> */
    private array $observedParticipantClasses = [];

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<class-string>  $resourcePageClasses
     */
    public function registerSubject(string $modelClass, array $resourcePageClasses = []): void
    {
        $this->subjectClasses[$modelClass] = array_values(array_unique([
            ...($this->subjectClasses[$modelClass] ?? []),
            ...$resourcePageClasses,
        ]));

        $this->observeSubjectDeletion($modelClass);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public function registerParticipant(string $modelClass): void
    {
        $this->participantClasses[$modelClass] = true;

        $this->observeParticipantDeletion($modelClass);
    }

    public function ensureSubject(Model $subject): void
    {
        if ($this->isSubjectRegistered($subject)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'Notes cannot be attached to [%s] because it has not been registered as a note subject.',
            $subject::class,
        ));
    }

    public function ensureParticipant(Model $participant): void
    {
        if ($this->isRegistered($participant, $this->participantClasses)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'Notes cannot assign or mention [%s] because it has not been registered as a note participant.',
            $participant::class,
        ));
    }

    public function clear(): void
    {
        $this->subjectClasses = [];
        $this->participantClasses = [];
    }

    public function supportsResourcePage(string $pageClass): bool
    {
        return array_any($this->subjectClasses, fn ($resourcePageClasses): bool => in_array($pageClass, $resourcePageClasses, true));
    }

    /**
     * @param  array<class-string<Model>, true>  $registeredClasses
     */
    private function isRegistered(Model $model, array $registeredClasses): bool
    {
        return array_any(array_keys($registeredClasses), fn (string $registeredClass): bool => $model instanceof $registeredClass);
    }

    private function isSubjectRegistered(Model $model): bool
    {
        return array_any(array_keys($this->subjectClasses), fn (string $registeredClass): bool => $model instanceof $registeredClass);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function observeSubjectDeletion(string $modelClass): void
    {
        if (isset($this->observedSubjectClasses[$modelClass])) {
            return;
        }

        // After the delete: another deleting listener (the Admin last-super-admin guard) may still refuse it.
        $modelClass::deleted(static function (Model $subject): void {
            // A record in the bin can come back, and its notes come back with it. Nobody can read them meanwhile.
            if (method_exists($subject, 'isForceDeleting') && ! $subject->isForceDeleting()) {
                return;
            }

            PruneNotesForDeletedSubjectAction::run($subject);
        });

        if (is_a($modelClass, Page::class, true)) {
            $this->observeSiteDeletion($modelClass);
        }

        $this->observedSubjectClasses[$modelClass] = true;
    }

    /**
     * The database takes the pages that exist only in a workspace away with their site, without a word to anyone, so
     * their notes are looked up while those pages are still there.
     *
     * @param  class-string<Page>  $modelClass
     */
    private function observeSiteDeletion(string $modelClass): void
    {
        /** @var WeakMap<Site, array<array-key, mixed>> $notes */
        $notes = new WeakMap;

        Site::deleting(static function (Site $site) use ($modelClass, $notes): void {
            if ($site->isForceDeleting()) {
                // EXPLAIN: the pages through their index on site_id, then each one's notes through the index on subject_type and subject_id.
                $notes[$site] = Note::query()
                    ->where('subject_type', (new $modelClass)->getMorphClass())
                    ->whereIn('subject_id', $modelClass::query()->withoutGlobalScopes()->where('site_id', $site->getKey())->select('id'))
                    ->pluck('id')
                    ->all();
            }
        });

        // Once the site is gone: until then its deletion may still be refused.
        Site::deleted(static function (Site $site) use ($notes): void {
            foreach (array_chunk($notes[$site] ?? [], 500) as $ids) {
                Note::query()->whereKey($ids)->get()->each(static function (Note $note): void {
                    $note->delete();
                });
            }

            unset($notes[$site]);
        });
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function observeParticipantDeletion(string $modelClass): void
    {
        if (isset($this->observedParticipantClasses[$modelClass])) {
            return;
        }

        $modelClass::deleted(static function (Model $participant): void {
            KeepAuthorNameOnNotesAction::run($participant);

            // An account in the bin can come back, with what it was asked to do.
            if (method_exists($participant, 'isForceDeleting') && ! $participant->isForceDeleting()) {
                return;
            }

            PruneNotesForDeletedParticipantAction::run($participant);
        });

        $this->observedParticipantClasses[$modelClass] = true;
    }
}
