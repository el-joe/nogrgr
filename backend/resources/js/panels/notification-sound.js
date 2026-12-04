/**
 * Live-notification chime, shared by every panel bell (admin, vendor, owner, affiliate).
 *
 *  - ringNotification() is called ONLY for notifications pushed live over Reverb (see
 *    notification-live.js); page loads, feed re-reads and "mark all read" never ring.
 *  - Browsers block audio until the visitor interacts with the page: the element is
 *    unlocked (muted play + pause) on the first pointerdown / keydown, and every play()
 *    rejection is swallowed silently.
 *  - Several pushes within THROTTLE_MS ring once.
 *  - [data-notification-sound-toggle] (speaker button in x-ui::notification-dropdown's
 *    header) mutes / unmutes; the choice is kept per viewer in localStorage (default on)
 *    and stays in sync across open tabs.
 *
 * The chime is an original CC0 sound synthesised by resources/audio/notification/generate.py.
 */
import chimeOgg from '../../audio/notification/chime.ogg';
import chimeMp3 from '../../audio/notification/chime.mp3';

const STORAGE_KEY = 'nogrgr.notification-sound';
const THROTTLE_MS = 2000;
const VOLUME = 0.6;

let audio = null;
let unlocked = false;
let lastRing = 0;
let bound = false;

function source() {
    const probe = document.createElement('audio');

    return probe.canPlayType?.('audio/ogg; codecs="vorbis"') ? chimeOgg : chimeMp3;
}

function element() {
    if (!audio && typeof Audio !== 'undefined') {
        audio = new Audio(source());
        audio.preload = 'auto';
        audio.volume = VOLUME;
    }

    return audio;
}

function attempt(player) {
    try {
        const result = player.play();

        return result && typeof result.then === 'function' ? result : Promise.resolve();
    } catch {
        return Promise.reject();
    }
}

export function isNotificationSoundMuted() {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === 'off';
    } catch {
        return false;
    }
}

function syncToggles() {
    const muted = isNotificationSoundMuted();

    document.querySelectorAll('[data-notification-sound-toggle]').forEach((button) => {
        const label = muted ? button.dataset.labelOff : button.dataset.labelOn;
        button.setAttribute('aria-pressed', String(!muted));
        button.toggleAttribute('data-muted', muted);

        if (label) {
            button.setAttribute('title', label);
        }
    });
}

export function setNotificationSoundMuted(muted) {
    try {
        window.localStorage.setItem(STORAGE_KEY, muted ? 'off' : 'on');
    } catch {
        // storage blocked (private mode): the toggle still reflects the choice for this page
    }

    syncToggles();
}

function unlock() {
    if (unlocked) {
        return;
    }

    unlocked = true;
    document.removeEventListener('pointerdown', unlock, true);
    document.removeEventListener('keydown', unlock, true);
    const player = element();

    if (!player) {
        return;
    }

    player.muted = true;
    attempt(player)
        .then(() => {
            // a live ring may have started meanwhile (it unmutes): let that one play
            if (player.muted) {
                player.pause();
                player.currentTime = 0;
            }
        })
        .catch(() => {})
        .finally(() => {
            player.muted = false;
        });
}

/**
 * Ring once for a live push (throttled, muted-aware, never throws or logs).
 * Returns true when a play() was attempted.
 */
export function ringNotification() {
    const now = Date.now();

    if (isNotificationSoundMuted() || now - lastRing < THROTTLE_MS) {
        return false;
    }

    const player = element();

    if (!player) {
        return false;
    }

    lastRing = now;
    player.muted = false;
    player.currentTime = 0;
    attempt(player).catch(() => {});

    return true;
}

export function initNotificationSound() {
    if (bound) {
        return;
    }

    bound = true;
    document.addEventListener('pointerdown', unlock, true);
    document.addEventListener('keydown', unlock, true);

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-notification-sound-toggle]');

        if (!button) {
            return;
        }

        event.preventDefault();
        setNotificationSoundMuted(!isNotificationSoundMuted());
    });

    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY) {
            syncToggles();
        }
    });

    syncToggles();
}
