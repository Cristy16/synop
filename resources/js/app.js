// The private vault's in-memory key and auto-lock (Phase 16, D-081).
import './vault/store.js';
import './vault/passwords.js';
import './vault/journal.js';

// Installable app: register the service worker (static assets + offline page, D-052).
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Page switches (wire:navigate): Livewire copies the new page's <html> attributes, which
// drops the "dark" class for a moment until Flux puts it back. Anything with a colour
// transition then fades from light to dark: a white flash in dark mode. So transitions
// are paused while the page swaps. It's a constructed stylesheet because the swap
// rewrites <html> attributes and the <head>, and this sheet is in neither.
const pauseTransitions = new CSSStyleSheet();
pauseTransitions.replaceSync('*, *::before, *::after { transition: none !important; }');

document.addEventListener('livewire:navigating', () => {
    if (! document.adoptedStyleSheets.includes(pauseTransitions)) {
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, pauseTransitions];
    }
});
document.addEventListener('livewire:navigated', () => {
    requestAnimationFrame(() => requestAnimationFrame(() => {
        document.adoptedStyleSheets = document.adoptedStyleSheets.filter((sheet) => sheet !== pauseTransitions);
    }));
});
