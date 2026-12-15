<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\Guardian\Testing\Concerns\ChecksPublishedTranslations;

uses(ChecksPublishedTranslations::class);

test('the published translations win over the bundled ones', function () {
    $this->assertPublishedTranslationsWin('guardian-notifications', dirname(__DIR__, 2).'/resources/lang');
});
