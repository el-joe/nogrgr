<?php

use App\Modules\Content\Notifications\ContactMessageNotification;
use App\Modules\Integrations\Enums\IntegrationSection;

/*
| Admin › Integrations › Mail › "Send through the queue" (decision #182): while off, the
| mail channel of queued notifications runs on the sync connection.
*/

it('offers the queue switch in the mail section, on by default', function (): void {
    $field = IntegrationSection::Mail->field('queue');

    expect($field)->not->toBeNull()->and($field->default)->toBeTrue();
});

it('sends the mail channel inline only while the switch is off', function (): void {
    $notification = new ContactMessageNotification('Sara', 'sara@example.test', 'Hello');

    config(['mail.queue' => true]);
    expect($notification->viaConnections())->toBe([]);

    config(['mail.queue' => false]);
    expect($notification->viaConnections())->toBe(['mail' => 'sync']);
});
