<?php

declare(strict_types=1);

namespace Capell\Notes\Support;

use Capell\Notes\Actions\PruneNotesForDeletedParticipantAction;
use Capell\Notes\Actions\PruneNotesForDeletedSubjectAction;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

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
            PruneNotesForDeletedSubjectAction::run($subject);
        });

        $this->observedSubjectClasses[$modelClass] = true;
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
            PruneNotesForDeletedParticipantAction::run($participant);
        });

        $this->observedParticipantClasses[$modelClass] = true;
    }
}
