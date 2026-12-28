<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Extenders\PageSchemaExtender;
use Capell\Admin\Filament\Resources\Pages\Pages\EditPage;
use Capell\Admin\Support\Schemas\AdminSchemaExtensionPipeline;
use Capell\Notes\Filament\Extenders\Page\NotesPageSchemaExtender;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Filament\Actions\Action;

it('lists a page\'s notes below its form only when the package is installed', function (bool $installed): void {
    InstalledRuntimeState::run(static function () use ($installed): void {
        $app = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('notes'), $installed);
        $extenders = array_map(static fn (object $extender): string => $extender::class, [...$app->tagged(PageSchemaExtender::TAG)]);
        $actions = $app->make(AdminSchemaExtensionPipeline::class)->resourceHeaderActions(EditPage::class);
        $names = array_map(static fn (Action $action): ?string => $action->getName(), $actions);

        expect(in_array(NotesPageSchemaExtender::class, $extenders, true))->toBe($installed)
            ->and($names)->not->toContain('createNote');
    });
})->with([false, true]);
