<?php

return [

    /**
     * 📋 Tables.
     *
     * On the `guardian.database_connection`.
     *
     * - `alert_preferences` – The optional alerts each user turned off.
     *
     * Don't rename them after migrating: the rollback reads these names.
     */
    'tables' => [
        'alert_preferences' => 'guardian_alert_preferences',
    ],

];
