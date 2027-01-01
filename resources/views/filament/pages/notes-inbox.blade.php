@php
    use Capell\Notes\Enums\NoteStatus;
    use Capell\Notes\Models\NoteAssignment;
    use Capell\Notes\Models\NoteMention;
@endphp

<x-filament-panels::page>
    @php($counts = $this->counts())
    @php($notes = $this->inboxNotes())

    <div
        data-capell-notes-inbox
        class="grid gap-4 md:grid-cols-2 xl:grid-cols-4"
    >
        <x-filament::section>
            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">
                {{ __('capell-notes::note.assigned_to_me') }}
            </div>
            <div class="mt-2 text-3xl font-semibold">
                {{ $counts->assigned }}
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">
                {{ __('capell-notes::note.mentions') }}
            </div>
            <div class="mt-2 text-3xl font-semibold">
                {{ $counts->mentions }}
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">
                {{ __('capell-notes::note.due_today') }}
            </div>
            <div class="mt-2 text-3xl font-semibold">
                {{ $counts->dueToday }}
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">
                {{ __('capell-notes::note.overdue') }}
            </div>
            <div class="mt-2 text-3xl font-semibold">
                {{ $counts->overdue }}
            </div>
        </x-filament::section>
    </div>

    <x-filament::section class="mt-6">
        <x-slot name="heading">
            {{ __('capell-notes::note.recent_notes') }}
        </x-slot>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <span class="text-sm font-medium text-gray-500 dark:text-gray-400">
                {{ __('capell-notes::note.filters.status') }}
            </span>

            <x-filament::button
                :color="$this->statusFilter === 'all' ? 'primary' : 'gray'"
                size="sm"
                wire:click="setStatusFilter('all')"
            >
                {{ __('capell-notes::note.filters.all') }}
            </x-filament::button>

            <x-filament::button
                :color="$this->statusFilter === 'open' ? 'primary' : 'gray'"
                size="sm"
                wire:click="setStatusFilter('open')"
            >
                {{ __('capell-notes::note.status.open') }}
            </x-filament::button>

            <x-filament::button
                :color="$this->statusFilter === 'resolved' ? 'primary' : 'gray'"
                size="sm"
                wire:click="setStatusFilter('resolved')"
            >
                {{ __('capell-notes::note.status.resolved') }}
            </x-filament::button>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            @foreach (['all', 'assigned', 'mentions', 'dueToday', 'overdue'] as $attention)
                <x-filament::button
                    :color="$this->attentionFilter === $attention ? 'primary' : 'gray'"
                    size="sm"
                    wire:click="setAttentionFilter('{{ $attention }}')"
                >
                    {{ __('capell-notes::note.filters.' . $attention) }}
                </x-filament::button>
            @endforeach
        </div>

        @if ($notes->isEmpty())
            <div
                class="rounded-lg border border-dashed border-gray-300 p-6 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
            >
                {{ __('capell-notes::note.empty_inbox') }}
            </div>
        @else
            <div
                class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 dark:divide-gray-800 dark:border-gray-800"
            >
                @foreach ($notes as $note)
                    <article class="space-y-3 p-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200"
                            >
                                {{ $this->statusLabel($note->status) }}
                            </span>

                            <span
                                class="text-xs text-gray-500 dark:text-gray-400"
                            >
                                {{ __('capell-notes::note.labels.subject') }}:
                                @if (($subjectUrl = $this->subjectUrl($note->subject)) !== null)
                                    <a
                                        href="{{ $subjectUrl }}"
                                        class="font-medium text-primary-600 underline-offset-2 hover:underline focus-visible:underline dark:text-primary-400"
                                        >{{ $this->subjectLabel($note->subject) }}</a
                                    >
                                @else
                                    {{ $this->subjectLabel($note->subject) }}
                                @endif
                            </span>
                        </div>

                        @if ($this->editingNoteId === $note->id)
                            <form
                                wire:submit="saveEditing"
                                class="space-y-2"
                            >
                                <label
                                    for="note-edit-{{ $note->id }}"
                                    class="sr-only"
                                >
                                    {{ __('capell-notes::note.edit_label') }}
                                </label>
                                <textarea
                                    id="note-edit-{{ $note->id }}"
                                    wire:model="editingBody"
                                    rows="4"
                                    class="block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                    @error('editingBody') aria-invalid="true" aria-describedby="note-edit-{{ $note->id }}-error" @enderror
                                ></textarea>
                                @error('editingBody')
                                    <p
                                        id="note-edit-{{ $note->id }}-error"
                                        role="alert"
                                        class="text-sm text-danger-600 dark:text-danger-400"
                                    >
                                        {{ $message }}
                                    </p>
                                @enderror

                                <div class="flex gap-2">
                                    <x-filament::button
                                        type="submit"
                                        size="xs"
                                    >
                                        {{ __('capell-notes::note.actions.save_edit') }}
                                    </x-filament::button>
                                    <x-filament::button
                                        color="gray"
                                        size="xs"
                                        wire:click="cancelEditing"
                                    >
                                        {{ __('capell-notes::note.actions.cancel_edit') }}
                                    </x-filament::button>
                                </div>
                            </form>
                        @else
                            <p class="whitespace-pre-wrap break-words text-sm leading-6 text-gray-950 dark:text-white">{{ $note->body }}</p>
                        @endif

                        <div
                            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400"
                        >
                            <span>
                                {{ __('capell-notes::note.labels.author') }}: {{ $this->authorLabel($note) }}
                            </span>

                            @if ($note->assignments->isNotEmpty())
                                <span>
                                    {{ __('capell-notes::note.labels.assigned') }}: {{ $note->assignments->map(fn (NoteAssignment $assignment): string => $this->userLabel($assignment->assignee))->implode(', ') }}
                                </span>
                            @endif

                            @if ($note->mentions->isNotEmpty())
                                <span>
                                    {{ __('capell-notes::note.labels.mentioned') }}: {{ $note->mentions->map(fn (NoteMention $mention): string => $this->userLabel($mention->mentioned))->implode(', ') }}
                                </span>
                            @endif
                        </div>

                        @if ($note->reminder?->delivery_failed_at !== null)
                            <p role="status">{{ __('capell-notes::note.reminder_unsent') }}</p>
                        @endif
                        @if ($note->reminder?->next_due_at !== null)
                            <p class="text-sm">{{ __('capell-notes::note.next_reminder', [
                                'local' => $note->reminder->next_due_at->setTimezone($note->reminder->schedule_version >= 2 ? $note->reminder->timezone : config('app.timezone', 'UTC'))->format('Y-m-d H:i T'),
                                'utc' => $note->reminder->next_due_at->utc()->format('Y-m-d H:i'),
                            ]) }}</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($note->status === NoteStatus::Resolved && $this->canManageNote('reopen', $note))
                                <x-filament::button
                                    color="gray"
                                    size="xs"
                                    wire:click="reopenNote({{ $note->id }})"
                                >
                                    {{ __('capell-notes::note.actions.reopen') }}
                                </x-filament::button>
                            @elseif ($note->status !== NoteStatus::Resolved && $this->canManageNote('resolve', $note))
                                <x-filament::button
                                    color="gray"
                                    size="xs"
                                    wire:click="resolveNote({{ $note->id }})"
                                >
                                    {{ __('capell-notes::note.actions.resolve') }}
                                </x-filament::button>
                            @endif

                            @if ($this->editingNoteId !== $note->id && $this->canManageNote('edit', $note))
                                <x-filament::button
                                    color="gray"
                                    size="xs"
                                    wire:click="startEditing({{ $note->id }})"
                                >
                                    {{ __('capell-notes::note.actions.edit') }}
                                </x-filament::button>
                            @endif

                            @if ($note->revisions_count > 0)
                                <x-filament::button
                                    color="gray"
                                    size="xs"
                                    wire:click="toggleHistory({{ $note->id }})"
                                    :aria-expanded="$this->historyNoteId === $note->id ? 'true' : 'false'"
                                >
                                    {{ $this->historyNoteId === $note->id ? __('capell-notes::note.actions.hide_history') : __('capell-notes::note.actions.show_history') }}
                                </x-filament::button>
                            @endif

                            @if ($this->hasIncompleteAssignmentForCurrentUser($note))
                                <x-filament::button
                                    color="gray"
                                    size="xs"
                                    wire:click="completeAssignment({{ $note->id }})"
                                >
                                    {{ __('capell-notes::note.actions.complete_assignment') }}
                                </x-filament::button>
                            @endif
                        </div>

                        @if ($this->historyNoteId === $note->id)
                            <section
                                aria-label="{{ __('capell-notes::note.history.heading') }}"
                                class="space-y-2 rounded-lg bg-gray-50 p-3 dark:bg-gray-900"
                            >
                                <h3 class="text-sm font-semibold">
                                    {{ __('capell-notes::note.history.heading') }}
                                </h3>
                                @foreach ($this->revisionsFor($note) as $revision)
                                    <div
                                        class="space-y-1 border-t border-gray-200 pt-2 text-sm dark:border-gray-800"
                                    >
                                        <p class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ __('capell-notes::note.history.edited_by', ['user' => $this->userLabel($revision->editedBy)]) }}
                                            <time
                                                datetime="{{ $revision->created_at?->toIso8601String() }}"
                                                >{{ $revision->created_at?->format('Y-m-d H:i') }}</time
                                            >
                                        </p>
                                        <p class="whitespace-pre-wrap break-words">{{ $revision->body }}</p>
                                    </div>
                                @endforeach
                            </section>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
        <nav
            class="mt-4 flex gap-2"
            aria-label="{{ __('capell-notes::note.pagination') }}"
        >
            <x-filament::button
                wire:click="previousPage"
                :disabled="$this->inboxPage <= 1"
                >{{ __('capell-notes::note.previous') }}</x-filament::button
            >
            <x-filament::button
                wire:click="nextPage"
                :disabled="! $this->hasMoreNotes"
                >{{ __('capell-notes::note.next') }}</x-filament::button
            >
        </nav>
    </x-filament::section>
</x-filament-panels::page>
