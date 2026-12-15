<?php

use Datalogix\Guardian\Support\Database\GuardianTables;
use Datalogix\GuardianNotifications\Support\Auth\AlertPreferences;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return app(AlertPreferences::class)->connectionName();
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(AlertPreferences::class)->table();

        if (GuardianTables::isAlreadyCreated($schema, $tableName, ['authenticatable_type', 'authenticatable_id', 'event', 'created_at'])) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
            $table->id();
            // A string: the keys of the user may be UUIDs or ULIDs, not only integers.
            $table->string('authenticatable_type');
            $table->string('authenticatable_id', 64);
            $table->string('event', 40);
            $table->unique(['authenticatable_type', 'authenticatable_id', 'event'], 'guardian_alert_preferences_user_event_unique');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(app(AlertPreferences::class)->table());
    }
};
