@php($companion = \App\Enums\Companion::current())
data-companion="{{ $companion->value }}" style="{{ $companion->cssVariables() }}"
