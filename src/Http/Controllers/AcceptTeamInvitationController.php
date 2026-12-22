<?php

namespace Filament\Jetstream\Http\Controllers;

use Filament\Jetstream\Contracts\AcceptsTeamInvitations;
use Filament\Jetstream\Jetstream;

/**
 * Handles the signed team invitation link.
 *
 * This is a controller rather than a route closure so that `php artisan
 * route:cache` stays safe. A closure bound to the plugin instance is cached
 * with that instance inside it, and Laravel unserializes cached closures with
 * an `allowed_classes` list that does not include the plugin, so the plugin
 * comes back as `__PHP_Incomplete_Class` and the route throws.
 */
class AcceptTeamInvitationController
{
    public function __invoke(string | int $invitation): mixed
    {
        $plugin = Jetstream::plugin();

        // If a custom closure is provided, use it (for backward compatibility).
        if ($plugin->acceptTeamInvitation !== null) {
            return $plugin->evaluate($plugin->acceptTeamInvitation, ['invitationId' => $invitation]);
        }

        // Otherwise, use the contract binding (custom action or default).
        return app(AcceptsTeamInvitations::class)->accept($invitation);
    }
}
