<div class="space-y-6">
    <x-guardian::slot place="alert-preferences.top" />

    <tk:form.section
        title:level="1"
        :toast="false"
        :title="__('Security alerts')"
        :subtitle="__('Choose which of these alerts you get. The others always come.')"
    >
        <x-guardian::slot place="alert-preferences.before" />

        @foreach ($alerts as $event => $label)
            <tk:checkbox :name="'enabled.'.$event" :$label />
        @endforeach

        <tk:submit :label="__('Save')" class="w-full" variant="accent" />
    </tk:form.section>

    <x-guardian::slot place="alert-preferences.after" />
</div>
