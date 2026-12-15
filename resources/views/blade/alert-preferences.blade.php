<x-guardian::card
    page="alert-preferences"
    :title="__('Security alerts')"
    :description="__('Choose which of these alerts you get. The others always come.')"
>
    <x-guardian::form wire:submit="submit">
        @foreach ($alerts as $event => $label)
            <x-guardian::checkbox
                :name="'enabled.'.$event"
                wire:key="alert-{{ $event }}"
            >{{ $label }}</x-guardian::checkbox>
        @endforeach

        <x-guardian::button type="submit" full>{{ __('Save') }}</x-guardian::button>
    </x-guardian::form>
</x-guardian::card>
