@props(['variant' => 'primary'])

<button type="button" data-widgets-button="{{ $variant }}" {{ $attributes }}>{{ $slot }}</button>
