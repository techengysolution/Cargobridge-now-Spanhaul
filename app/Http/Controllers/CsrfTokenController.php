<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The token the browser should sign its next write with.
 *
 * The sign-in form is a plain POST, so the token it carries is printed into the
 * page when that page is rendered. That token can be stale by the time somebody
 * presses the button: the four Spanhaul addresses share one secure session, so
 * signing in or out anywhere in the same browser rotates the token that is
 * sitting in an open tab — and on a phone, a tab restored from the background
 * can be hours old. The server refuses the stale token (correctly), and the
 * person is told their session expired, which is not what happened and not
 * something they can act on.
 *
 * So the form asks for the current token at the moment it is submitted. Nothing
 * is weakened by this: it is the same secret the page already carries, read from
 * the same session, and every write is still checked against it. It only means
 * the value is current instead of remembered.
 */
class CsrfTokenController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // Reading the token starts the session if there isn't one yet, and the
        // response carries that session's cookie — which is half the fix: the
        // next POST is bound to a session that actually exists server-side.
        return response()->json(['token' => $request->session()->token()]);
    }
}
