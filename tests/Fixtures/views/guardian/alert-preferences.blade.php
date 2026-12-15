<div>
    <x-guardian::slot place="alert-preferences.top" />
    <x-guardian::slot place="alert-preferences.before" />
    guardian test page: alert-preferences {{ collect($alerts)->keys()->join(',') }}
    <x-guardian::slot place="alert-preferences.after" />
</div>
