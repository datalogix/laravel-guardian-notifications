<?php

namespace Datalogix\GuardianNotifications\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;

class NotificationsConfigurationException extends ConfigurationException
{
    /**
     * @param  array<int, string>  $channels
     */
    public static function unknownChannels(string $fortressId, array $channels): self
    {
        return new self("The fortress [{$fortressId}] sends its security alerts through [".implode(', ', $channels).'], which are not one of: mail, database.');
    }

    public static function newDevicesWithoutTracking(string $fortressId): self
    {
        return new self("The fortress [{$fortressId}] alerts of the logins from a new device without tracking the devices: add ->plugin(DevicesPlugin::make()) to it.");
    }
}
