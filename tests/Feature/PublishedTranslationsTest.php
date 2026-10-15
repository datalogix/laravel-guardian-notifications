<?php

namespace Datalogix\GuardianNotifications\Tests\Feature;

use Datalogix\GuardianNotifications\Tests\TestCase;
use Illuminate\Support\Facades\File;

class PublishedTranslationsTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory($this->app->langPath('vendor/guardian-notifications'));

        parent::tearDown();
    }

    public function test_the_mail_is_translated(): void
    {
        $this->assertSame('Endereço IP: 127.0.0.1', __('IP address: :ip', ['ip' => '127.0.0.1'], 'pt_BR'));
    }

    public function test_the_published_translations_win_over_the_bundled_ones(): void
    {
        File::ensureDirectoryExists($this->app->langPath('vendor/guardian-notifications'));
        File::put($this->app->langPath('vendor/guardian-notifications/pt_BR.json'), json_encode(['IP address: :ip' => 'IP: :ip']));

        $this->assertSame('IP: 127.0.0.1', __('IP address: :ip', ['ip' => '127.0.0.1'], 'pt_BR'));
    }
}
