<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Created by Mike Hayward — github.com/Skonamonkey
//
// Display-timezone handling.
//
// Everything is STORED in UTC. Every timestamp in the database, and every timestamp
// the API returns, is UTC, and it stays that way. This file changes only how a
// timestamp is *rendered*, so there is no data migration and nothing to undo: turning
// the setting off cannot corrupt anything, because nothing was ever stored in local time.
//
// Resolution order, highest priority first:
//
//   1. `display_timezone` in the settings table  — explicit, set by an admin
//   2. the TZ environment variable                — explicit, set by the operator
//   3. the zone the browser reported at login     — automatic, held in the session
//   4. UTC
//
// Deliberately NOT applied to durations. "Connected for 2h 10m" is the difference
// between two UTC instants and is zone-independent; converting it would shift it by
// the offset and be wrong.

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/api.php';

/**
 * Is this a timezone PHP will accept? Unlike the API side (which checks against the
 * runtime's IANA list), DateTimeZone is the authoritative test available here.
 */
function display_timezone_valid(string $tz): bool {
    if ($tz === '') {
        return false;
    }
    try {
        new DateTimeZone($tz);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * The zone named in the settings table, or '' if unset/invalid.
 * Fetched once per request and cached — a page renders many timestamps and this
 * would otherwise be an HTTP round trip each time.
 */
function display_timezone_setting(): string {
    static $setting = null;
    if ($setting === null) {
        $setting = '';
        $resp    = api_get('/timezone');
        $value   = is_array($resp) ? ($resp['display_timezone'] ?? '') : '';
        if (is_string($value) && display_timezone_valid($value)) {
            $setting = $value;
        }
    }
    return $setting;
}

/** Where the effective zone came from: setting | env | browser | utc. */
function display_timezone_source(): string {
    if (display_timezone_setting() !== '') {
        return 'setting';
    }
    $env = trim((string) getenv('TZ'));
    if ($env !== '' && display_timezone_valid($env)) {
        return 'env';
    }
    session_init();
    $sess = $_SESSION['timezone'] ?? '';
    if (is_string($sess) && $sess !== '' && display_timezone_valid($sess)) {
        return 'browser';
    }
    return 'utc';
}

/** The effective IANA zone used for rendering. Never empty — falls back to UTC. */
function display_timezone(): string {
    static $zone = null;
    if ($zone !== null) {
        return $zone;
    }

    switch (display_timezone_source()) {
        case 'setting':
            $zone = display_timezone_setting();
            break;
        case 'env':
            $zone = trim((string) getenv('TZ'));
            break;
        case 'browser':
            session_init();
            $zone = (string) ($_SESSION['timezone'] ?? '');
            break;
        default:
            $zone = 'UTC';
    }

    // Belt and braces: a zone that got this far should be valid, but rendering must
    // never throw, so a bad value degrades to UTC rather than a 500.
    if (!display_timezone_valid($zone)) {
        $zone = 'UTC';
    }
    return $zone;
}

/** Convert a stored UTC timestamp into a DateTime in the display zone. */
function display_dt(?string $utcTs): ?DateTime {
    if (!$utcTs) {
        return null;
    }
    try {
        $d = new DateTime($utcTs, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return null;
    }
    return $d->setTimezone(new DateTimeZone(display_timezone()));
}

/**
 * Render a stored UTC timestamp in the display zone.
 * Returns $fallback for empty or unparseable input so callers can pass it straight
 * through without their own guard.
 */
function display_ts(?string $utcTs, string $format = 'Y-m-d H:i', string $fallback = '—'): string {
    $d = display_dt($utcTs);
    return $d ? $d->format($format) : $fallback;
}

/** Remember the zone the browser reported, for use as the automatic default. */
function set_session_timezone(string $tz): void {
    session_init();
    if (display_timezone_valid($tz)) {
        $_SESSION['timezone'] = $tz;
    }
}
