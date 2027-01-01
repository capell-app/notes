<?php

declare(strict_types=1);

use Capell\Notes\Data\UserAttentionCountData;

require_once dirname(__DIR__, 2) . '/NotesTestCase.php';

it('carries user attention counts as typed data', function (): void {
    $data = new UserAttentionCountData(
        assigned: 2,
        dueToday: 3,
        overdue: 1,
        mentions: 4,
    );

    expect($data->assigned)->toBe(2)
        ->and($data->dueToday)->toBe(3)
        ->and($data->overdue)->toBe(1)
        ->and($data->mentions)->toBe(4)
        ->and($data->total())->toBe(10);
});
