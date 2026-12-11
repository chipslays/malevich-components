{{-- malevich-components
<x-malevich::button.group aria-label="View">
    <x-malevich::button variant="surface" color="secondary">List</x-malevich::button>
    <x-malevich::button variant="solid" color="contrast">Board</x-malevich::button>
    <x-malevich::button variant="surface" color="secondary">Calendar</x-malevich::button>
</x-malevich::button.group>
--}}

@props([
    'orientation' => 'horizontal',
])

@base([
    'isolate inline-flex align-middle',
    '[&>:focus-visible]:z-10',
    // Ignore hidden controls and template elements when finding the edges.
    '[&>:nth-child(n+2_of_:not([hidden],script,style,template))]:mx-0',
    '[&>:nth-last-child(n+2_of_:not([hidden],script,style,template))]:mx-0',
])

@option('orientation', [
    'horizontal' => [
        'flex-row items-center',
        '[&>:nth-child(n+2_of_:not([hidden],script,style,template))]:rounded-s-none',
        '[&>:nth-child(n+2_of_:not([hidden],script,style,template))]:border-s-0',
        '[&>:nth-last-child(n+2_of_:not([hidden],script,style,template))]:rounded-e-none',
        '[&>:nth-last-child(n+2_of_:not([hidden],script,style,template))[data-button-borderless]]:border-e-current/25',
    ],
    'vertical' => [
        'flex-col',
        '[&>:nth-child(n+2_of_:not([hidden],script,style,template))]:rounded-t-none',
        '[&>:nth-child(n+2_of_:not([hidden],script,style,template))]:border-t-0',
        '[&>:nth-last-child(n+2_of_:not([hidden],script,style,template))]:rounded-b-none',
        '[&>:nth-last-child(n+2_of_:not([hidden],script,style,template))[data-button-borderless]]:border-b-current/25',
    ],
])

<div @attributes(merge: ['role' => 'group'])>
    {{ $slot }}
</div>
