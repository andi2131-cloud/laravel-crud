@if (! empty($menuItem['children']))
    <flux:sidebar.group
        :heading="__($menuItem['title'])"
        :icon="$menuItem['icon']"
        expandable
        :expanded="$menuFilter->hasActiveDescendant($menuItem)"
    >
        @foreach ($menuItem['children'] as $childMenuItem)
            @include('layouts.app.menu-item', ['menuItem' => $childMenuItem, 'menuFilter' => $menuFilter])
        @endforeach
    </flux:sidebar.group>
@else
    @php($isExternal = filter_var($menuItem['route'], FILTER_VALIDATE_URL))
    @php($isPlaceholder = $menuItem['route'] === '#')

    @if ($isExternal)
        <flux:sidebar.item
            :icon="$menuItem['icon']"
            :href="$menuItem['route']"
            :current="$menuFilter->isCurrent($menuItem)"
            target="_blank"
            rel="noopener noreferrer"
        >
            {{ __($menuItem['title']) }}
        </flux:sidebar.item>
    @elseif ($isPlaceholder)
        <flux:sidebar.item
            :icon="$menuItem['icon']"
            :href="$menuItem['route']"
            :current="$menuFilter->isCurrent($menuItem)"
        >
            {{ __($menuItem['title']) }}
        </flux:sidebar.item>
    @else
        <flux:sidebar.item
            :icon="$menuItem['icon']"
            :href="route($menuItem['route'])"
            :current="$menuFilter->isCurrent($menuItem)"
            wire:navigate
        >
            {{ __($menuItem['title']) }}
        </flux:sidebar.item>
    @endif
@endif