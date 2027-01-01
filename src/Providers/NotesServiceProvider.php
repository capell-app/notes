<?php

declare(strict_types=1);

namespace Capell\Notes\Providers;

use Capell\Admin\Contracts\Extenders\PageSchemaExtender;
use Capell\Admin\Contracts\Extenders\ResourceHeaderActionExtender;
use Capell\Admin\Filament\Resources\Pages\Pages\EditPage;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\TableName;
use Capell\Notes\Console\DemoCommand;
use Capell\Notes\Console\SendDueNoteRemindersCommand;
use Capell\Notes\Filament\Extenders\Page\CreateNoteResourceHeaderActionExtender;
use Capell\Notes\Filament\Extenders\Page\NotesPageSchemaExtender;
use Capell\Notes\Models\Note;
use Capell\Notes\Models\NoteAssignment;
use Capell\Notes\Models\NoteMention;
use Capell\Notes\Models\NoteReminder;
use Capell\Notes\Models\NoteRevision;
use Capell\Notes\Policies\NotePolicy;
use Capell\Notes\Support\NotesManager;
use Capell\Notes\Support\UserAttentionCountsCache;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;
use Spatie\LaravelPackageTools\Package;

final class NotesServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-notes';

    public static string $packageName = 'capell-app/notes';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasCommand(DemoCommand::class)
            ->hasCommand(SendDueNoteRemindersCommand::class)
            ->hasMigrations([
                '2026_05_10_190862_01_create_notes_tables',
                '2026_07_10_000002_encrypt_note_bodies',
                '2026_10_22_000001_add_note_reminder_schedule_state',
                '2026_11_20_000001_create_note_revisions_table',
                '2026_12_30_000001_add_author_name_to_notes_table',
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        $this->app->register(ConsoleServiceProvider::class);

        parent::registeringPackage();

        Gate::policy(Note::class, NotePolicy::class);
        $this->app->singleton(NotesManager::class);
        $this->app->scoped(UserAttentionCountsCache::class);
        $this->app->register(AdminServiceProvider::class);

    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this->app->tag([CreateNoteResourceHeaderActionExtender::class], ResourceHeaderActionExtender::TAG);
        $this->app->tag([NotesPageSchemaExtender::class], PageSchemaExtender::TAG);
        $this->registerModels();
        $this->registerDefaultSubjects();
        $this->registerDefaultParticipants();
        $this->registerProtectedTables();
        $this->registerReminderSchedule();
    }

    private function registerModels(): self
    {
        $models = [
            Note::class,
            NoteAssignment::class,
            NoteMention::class,
            NoteReminder::class,
            NoteRevision::class,
        ];

        $this->surface()->models($models);
        CapellCore::registerModels($models);

        return $this;
    }

    private function registerProtectedTables(): self
    {
        CapellCore::registerProtectedTable(TableName::resolve('notes'));
        CapellCore::registerProtectedTable(TableName::resolve('note_assignments'));
        CapellCore::registerProtectedTable(TableName::resolve('note_mentions'));
        CapellCore::registerProtectedTable(TableName::resolve('note_reminders'));
        CapellCore::registerProtectedTable(TableName::resolve('note_revisions'));

        return $this;
    }

    private function registerDefaultParticipants(): self
    {
        $userModel = config('auth.providers.users.model');

        if (is_string($userModel) && is_a($userModel, Model::class, true)) {
            resolve(NotesManager::class)->registerParticipant($userModel);
        }

        return $this;
    }

    private function registerDefaultSubjects(): self
    {
        resolve(NotesManager::class)->registerSubject(Page::class, [EditPage::class]);

        return $this;
    }

    private function registerReminderSchedule(): self
    {
        if (config('capell-notes.reminders.schedule_enabled', true) !== true) {
            return $this;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('capell:notes:send-due-reminders')
                ->everyFiveMinutes()
                ->withoutOverlapping()
                ->onOneServer();
        });

        return $this;
    }
}
