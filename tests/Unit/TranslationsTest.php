<?php

namespace Datalogix\GuardianNotifications\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['Security alerts'];
    }

    protected static function knownViewLines(): array
    {
        return ['Security alerts', 'Save'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Hello!', 'Your alert preferences were saved.'];
    }
}
