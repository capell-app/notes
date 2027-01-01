<?php

declare(strict_types=1);

namespace Capell\Notes\Actions;

use Capell\Notes\Models\Note;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Writes the name of somebody who leaves onto the notes they wrote, so the notes still say who they are from.
 *
 * @method static void run(Model $author)
 */
final class KeepAuthorNameOnNotesAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $author): void
    {
        $name = $author->getAttribute('name');

        if (! is_string($name) || $name === '') {
            return;
        }

        // Not through the model: the note itself has not changed, so its date stays.
        Note::query()->whereMorphedTo('author', $author)->toBase()->update(['author_name' => mb_substr($name, 0, 255)]);
    }
}
