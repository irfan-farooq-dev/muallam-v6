<?php

/*
 * The "Updating" page. Loaded by public/index.php before anything else, because right after an upload the new code runs
 * against the old database and the old cached settings until the scheduler has finished `site:deploy`.
 *
 * site:package puts INCOMING_RELEASE first in the zip, so this starts with the first extracted file; it ends when
 * DeploySite writes the release to storage/app/deployed-release. If a deploy gets stuck, the site opens again after
 * 10 minutes, counted from when the file was extracted (its change time; the zip keeps the older modified time).
 *
 * Plain PHP on purpose: no Composer, Laravel or database, any of which may be half updated.
 */
(static function (string $base): void {
    $incoming = $base.'/INCOMING_RELEASE';

    if (! is_file($incoming)) {
        return;
    }

    $release = trim((string) @file_get_contents($incoming));
    $deployed = trim((string) @file_get_contents($base.'/storage/app/deployed-release'));

    // "abc-1" is the same release run again by hand (RELEASE edited on the server).
    if ($release === '' || str_starts_with($deployed, $release) || time() - (int) @filectime($incoming) > 600) {
        return;
    }

    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');

    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json');
        echo '{"message":"The site is being updated. Please try again in a minute."}';
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');

    // Only a page that was being opened can load itself again; a sent form can't.
    $isOpening = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
    $refresh = $isOpening ? '<meta http-equiv="refresh" content="20">' : '';
    $next = $isOpening
        ? 'This page opens by itself when it is ready.'
        : 'What you just sent was not saved. Wait a minute, go back and send it again.';

    echo <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            {$refresh}
            <title>Updating | Muallam</title>
            <style>
                :root { color-scheme: light dark; }
                body { margin: 0; min-height: 100vh; display: grid; place-items: center; text-align: center; background: #f5f7fb; color: #252525;
                    font-family: Poppins, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
                main { padding: 2rem 1.5rem; max-width: 30rem; }
                .name { font-weight: 700; font-size: 1.5rem; color: #0d6efd; }
                h1 { font-size: 1.6rem; margin: 1.5rem 0 0.75rem; }
                p { margin: 0 0 0.5rem; line-height: 1.6; color: #5c6570; }
                .spinner { width: 2.25rem; height: 2.25rem; margin: 2rem auto 0; border: 3px solid rgba(13, 110, 253, 0.2); border-top-color: #0d6efd;
                    border-radius: 50%; animation: spin 1s linear infinite; }
                @keyframes spin { to { transform: rotate(360deg); } }
                @media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
                @media (prefers-color-scheme: dark) {
                    body { background: #1f2030; color: #f1f1f8; }
                    p { color: #b6b8cc; }
                    .name { color: #7aa7ff; }
                }
            </style>
        </head>
        <body>
            <main>
                <div class="name">Muallam</div>
                <div class="spinner"></div>
                <h1>Updating, back in a minute</h1>
                <p>We are adding something new to the site. It usually takes one to three minutes.</p>
                <p>{$next}</p>
            </main>
        </body>
        </html>
        HTML;

    exit;
})(dirname(__DIR__));
