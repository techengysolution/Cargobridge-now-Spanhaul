<?php

/**
 * read-page.php — what a page really receives, read read-only from inside the app.
 *
 * Why this exists: on 2026-09-25 the owner reported the control portal as empty. The
 * data was in the payload the whole time — the phone's stylesheet was hiding it. This
 * probe is how that was established, and it is the first thing to run whenever a page
 * "shows nothing": it answers "does the server put the records in the props?" without a
 * browser, without the host's bot challenge, and without touching a real person's session.
 *
 * It handles the request through Laravel's own kernel as a chosen user, on a throwaway
 * session it deletes before it finishes. Read-only: it never posts, never writes app data,
 * and never prints secrets, .env values or customer identifiers.
 *
 * Usage (from the app directory on the live server or the test bed):
 *
 *   PROBE_URL=https://control.techengysolutions.com/companies \
 *   php artisan tinker --execute="require \"/tmp/read-page.php\";"
 *
 * Environment:
 *   PROBE_URL    full URL to read (default: the owner portal's companies page)
 *   PROBE_EMAIL  sign in as this account (default: the first active account that fits
 *                the portal — owner portal: a platform owner; service portal: a company user)
 *   PROBE_PROP   dot path of a prop to print on its own (e.g. companies.data.0.name)
 *   PROBE_JSON   set to 1 to print the whole props object as JSON
 *
 * Notes for the next person:
 *   • Ask for HTML, not `X-Inertia` JSON: a hand-made session carries no asset version,
 *     and Inertia answers a version mismatch with 409 and an empty body.
 *   • The tracking portal identifies importers by phone (`portal_customers`), not by a
 *     User account, so this probe reports that plainly instead of failing strangely.
 *   • Never point PROBE_EMAIL at somebody else's account while they are working.
 */

$url = getenv('PROBE_URL') ?: 'https://' . config('portals.owner_domain') . '/companies';
$wantedEmail = getenv('PROBE_EMAIL') ?: null;
$propPath = getenv('PROBE_PROP') ?: null;
$asJson = (bool) getenv('PROBE_JSON');

$host = parse_url($url, PHP_URL_HOST);
$portal = \App\Http\Middleware\UsePortalIdentity::portalFor($host);

echo "probe_url={$url}\n";
echo "host={$host} portal=" . ($portal ?: 'not a user portal') . "\n";

if ($portal === null) {
    echo "note: this host holds no User identity (the tracking portal recognises importers by phone).\n";
    echo "      read it with a browser instead — see docs/AI-DEVELOPER-WORKFLOW.md §6.2.\n";

    return;
}

/* Choose a plausible account for this portal unless one was named. */
if ($wantedEmail) {
    $user = \App\Models\User::where('email', $wantedEmail)->first();
} elseif ($portal === 'owner') {
    $user = \App\Models\User::where('role', 'system_admin')->where('is_active', true)->first();
} else {
    $user = \App\Models\User::whereNotNull('company_id')->where('is_active', true)->orderBy('id')->first();
}

if (! $user) {
    echo "no account fits the '{$portal}' portal — nothing to read\n";

    return;
}

echo 'signed_in_as_id=' . $user->id
    . ' role=' . $user->role
    . ' company_id=' . ($user->company_id ?? 'null')
    . ' portal_owner=' . var_export($user->isPlatformOwner(), true) . "\n";

/* A throwaway session, exactly the shape the identity middleware expects. */
$session = app('session.store');
$session->setId(\Illuminate\Support\Str::random(40));
$session->start();
$session->put('login_web_' . sha1(\Illuminate\Auth\SessionGuard::class), $user->id);
$session->put(\App\Http\Middleware\UsePortalIdentity::SESSION_KEY, [$portal => $user->id]);
$session->save();
$sid = $session->getId();

$request = \Illuminate\Http\Request::create($url, 'GET');
$request->headers->set('Accept', 'text/html, application/xhtml+xml');
$request->setLaravelSession($session);

$response = app()->handle($request);
$body = (string) $response->getContent();

echo 'status=' . $response->getStatusCode() . ' bytes=' . strlen($body) . "\n";

if (! preg_match('/data-page="([^"]+)"/', $body, $m)) {
    echo "no Inertia page object in the response (a redirect or a plain view?)\n";
    echo 'first 200 bytes: ' . substr(str_replace("\n", ' ', $body), 0, 200) . "\n";
} else {
    $page = json_decode(html_entity_decode($m[1], ENT_QUOTES), true) ?: [];
    $props = is_array($page) ? ($page['props'] ?? []) : [];
    echo 'component=' . ($page['component'] ?? '?') . "\n";
    echo 'props_keys=' . implode(', ', array_keys($props)) . "\n";

    if ($propPath) {
        $value = data_get($props, $propPath);
        echo 'prop[' . $propPath . ']=' . (is_scalar($value) ? $value : json_encode($value)) . "\n";
    }

    /* Summarise the first collection-looking prop: that is nearly always the list the
       page is about, and its length is the number the owner is judging. */
    foreach ($props as $key => $value) {
        if (is_array($value) && array_key_exists('data', $value) && is_array($value['data'])) {
            echo "list[{$key}]: total=" . ($value['total'] ?? count($value['data']))
                . ' rows_in_payload=' . count($value['data']) . "\n";
            foreach (array_slice($value['data'], 0, 5) as $row) {
                if (is_array($row)) {
                    $id = array_intersect_key($row, array_flip(['id', 'name', 'reference', 'tracking', 'internal_id', 'status']));
                    echo '   row: ' . json_encode($id) . "\n";
                }
            }

            break;
        }
        if (is_array($value) && $value !== [] && array_is_list($value)) {
            echo "list[{$key}]: rows_in_payload=" . count($value) . "\n";

            break;
        }
    }

    if ($asJson) {
        echo "props_json=" . json_encode($props) . "\n";
    }
}

app('db')->table('sessions')->where('id', $sid)->delete();
echo "throwaway_session_deleted=yes\n";
