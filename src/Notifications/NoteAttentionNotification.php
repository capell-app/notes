<?php

declare(strict_types=1);

namespace Capell\Notes\Notifications;

use Capell\Admin\Support\AdminPanelEntrypoint;
use Capell\Admin\Support\Users\AccountEmail;
use Capell\Notes\Filament\Pages\NotesInboxPage;
use Capell\Notes\Models\Note;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class NoteAttentionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private readonly int|string $noteId;

    public function __construct(
        Note $note,
        private readonly string $type,
    ) {
        $noteId = $note->getKey();

        throw_unless(is_int($noteId) || is_string($noteId), InvalidArgumentException::class);

        $this->noteId = $noteId;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = config('capell-notes.notifications.channels', ['database']);

        if (! is_array($channels)) {
            return Schema::hasTable('notifications') ? ['database'] : [];
        }

        return array_values(array_filter(
            $channels,
            static fn (mixed $channel): bool => is_string($channel)
                && $channel !== ''
                && ($channel !== 'database' || Schema::hasTable('notifications')),
        ));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $this->languageOf($notifiable);

        return (new MailMessage)
            ->subject((string) __('capell-notes::note.notification_mail.' . $this->type . '.subject', [], $locale))
            ->line((string) __('capell-notes::note.notification_mail.' . $this->type . '.line', [], $locale));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'note_id' => $this->noteId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $locale = $this->languageOf($notifiable);

        return [
            ...$this->toArray($notifiable),
            ...FilamentNotification::make()
                ->title((string) __('capell-notes::note.notification_mail.' . $this->type . '.subject', [], $locale))
                ->body((string) __('capell-notes::note.notification_mail.' . $this->type . '.line', [], $locale))
                ->actions([
                    Action::make('openNotes')
                        ->label(__('capell-notes::note.actions.open_notes', [], $locale))
                        ->url(NotesInboxPage::getUrl(panel: AdminPanelEntrypoint::panel())),
                ])
                ->getDatabaseMessage(),
        ];
    }

    /** The admin language of the person who reads it. The queue worker runs in the installation's. */
    private function languageOf(object $notifiable): ?string
    {
        return $notifiable instanceof Model ? AccountEmail::locale($notifiable) : null;
    }
}
