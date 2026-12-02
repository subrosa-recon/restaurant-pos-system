import './bootstrap';

/**
 * Restaurant POS — frontend bootstrap.
 *
 * Livewire v4 ships Alpine and its own runtime. This file only wires the
 * browser-level concerns that Livewire should not own:
 *   - SPA navigation lifecycle hooks (wire:navigate)
 *   - Thermal receipt printing
 *   - Kitchen alert sounds (Web Audio, no binary assets required)
 *   - Connection state broadcasting
 */

const SOUND_STORAGE_KEY = 'kds.soundOn';

const state = {
    soundEnabled: readSoundPreference(),
    audioContext: null,
};

function readSoundPreference() {
    try {
        const explicitPreference = localStorage.getItem('kds_sound_enabled');

        if (explicitPreference !== null) {
            return explicitPreference !== 'false';
        }

        return JSON.parse(localStorage.getItem(SOUND_STORAGE_KEY) ?? 'true') !== false;
    } catch {
        return true;
    }
}

function audioContext() {
    if (state.audioContext) {
        return state.audioContext;
    }

    const Context = window.AudioContext || window.webkitAudioContext;

    if (!Context) {
        return null;
    }

    try {
        state.audioContext = new Context();
    } catch {
        return null;
    }

    return state.audioContext;
}

/**
 * Play a short two-tone kitchen chime. Called when a new ticket arrives.
 */
function playAlertSound({ force = false } = {}) {
    if (!force && !state.soundEnabled) {
        return;
    }

    const context = audioContext();

    if (!context) {
        return;
    }

    if (context.state === 'suspended') {
        context.resume().catch(() => {});
    }

    const now = context.currentTime;
    const tones = [
        { frequency: 880, start: 0, duration: 0.12 },
        { frequency: 1174.66, start: 0.16, duration: 0.18 },
    ];

    tones.forEach(({ frequency, start, duration }) => {
        const oscillator = context.createOscillator();
        const gain = context.createGain();

        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, now + start);

        gain.gain.setValueAtTime(0.0001, now + start);
        gain.gain.exponentialRampToValueAtTime(0.22, now + start + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + start + duration);

        oscillator.connect(gain);
        gain.connect(context.destination);
        oscillator.start(now + start);
        oscillator.stop(now + start + duration + 0.02);
    });
}

/** Print the server-rendered 80mm receipt container. */
function printThermalReceipt() {
    const receipt = document.getElementById('thermal-receipt-root');

    if (!receipt) {
        console.warn('[RestaurantPOS] #thermal-receipt-root is not present on this page.');

        return;
    }

    if (receipt.innerHTML.trim() === '') {
        console.warn('[RestaurantPOS] Nothing to print: receipt container is empty.');

        return;
    }

    document.documentElement.dataset.printing = 'true';

    const cleanup = () => {
        delete document.documentElement.dataset.printing;
        window.removeEventListener('afterprint', cleanup);
    };

    window.addEventListener('afterprint', cleanup);
    window.print();
}

function setSoundEnabled(enabled) {
    state.soundEnabled = Boolean(enabled);

    try {
        localStorage.setItem(SOUND_STORAGE_KEY, JSON.stringify(state.soundEnabled));
        localStorage.setItem('kds_sound_enabled', String(state.soundEnabled));
    } catch {
        // Storage can be unavailable in private/kiosk modes; in-memory is fine.
    }

    window.dispatchEvent(
        new CustomEvent('restaurant:sound-changed', {
            detail: { enabled: state.soundEnabled },
        }),
    );
}

/**
 * Public API for Blade/Alpine/Livewire call sites.
 */
window.RestaurantPOS = {
    printReceipt: printThermalReceipt,
    playAlert: playAlertSound,
    setSoundEnabled,
    isSoundEnabled: () => state.soundEnabled,
};

/* -------------------------------------------------------------------------
 | Livewire v4 lifecycle hooks
 | ---------------------------------------------------------------------- */

function registerLivewireHooks() {
    const Livewire = window.Livewire;

    if (!Livewire || typeof Livewire.hook !== 'function') {
        return;
    }

    // Announce each morph so Alpine components can react after hydration.
    Livewire.hook('morph.updated', ({ el }) => {
        if (el instanceof HTMLElement) {
            el.dispatchEvent(new CustomEvent('restaurant:morphed', { bubbles: false }));
        }
    });

    Livewire.on('kds-new-ticket', () => {
        try {
            if (localStorage.getItem('kds_sound_enabled') === 'false' || !readSoundPreference()) {
                return;
            }

            playAlertSound({ force: true });
        } catch {
            // Audio and browser storage are optional in kiosk/headless contexts.
        }
    });
}

// Livewire may already be initialised when this deferred module runs, so
// support both orderings instead of relying on a single event.
if (window.Livewire) {
    registerLivewireHooks();
} else {
    document.addEventListener('livewire:init', registerLivewireHooks, { once: true });
}

// Focus management for SPA navigation: move focus to the main landmark so
// keyboard and screen-reader users are not stranded mid-page.
document.addEventListener('livewire:navigated', () => {
    const main = document.querySelector('main');

    if (main && !main.hasAttribute('tabindex')) {
        main.setAttribute('tabindex', '-1');
    }

    main?.focus({ preventScroll: true });
});

/* -------------------------------------------------------------------------
 | Browser-level event listeners
 | ---------------------------------------------------------------------- */

window.addEventListener('restaurant:print-receipt', printThermalReceipt);

window.addEventListener('open-z-report', (event) => {
    const url = event.detail?.url;

    if (typeof url === 'string' && url !== '') {
        window.open(url, '_blank', 'noopener');
    }
});

window.addEventListener('restaurant:play-alert', (event) => {
    playAlertSound({ force: Boolean(event.detail?.force) });
});

window.addEventListener('kds-sound-toggled', (event) => {
    setSoundEnabled(Boolean(event.detail?.enabled));
});

window.addEventListener('online', () => {
    window.dispatchEvent(new CustomEvent('restaurant:connection-changed', { detail: { online: true } }));
});

window.addEventListener('offline', () => {
    window.dispatchEvent(new CustomEvent('restaurant:connection-changed', { detail: { online: false } }));
});

// Browsers require a user gesture before audio can start. Prime the context
// on the first interaction and then detach the listeners.
const primeAudio = () => {
    const context = audioContext();

    if (context && context.state === 'suspended') {
        context.resume().catch(() => {});
    }

    window.removeEventListener('pointerdown', primeAudio);
    window.removeEventListener('keydown', primeAudio);
};

window.addEventListener('pointerdown', primeAudio, { once: true });
window.addEventListener('keydown', primeAudio, { once: true });
