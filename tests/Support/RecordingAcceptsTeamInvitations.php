<?php

namespace Filament\Jetstream\Tests\Support;

use Filament\Jetstream\Contracts\AcceptsTeamInvitations;
use Illuminate\Http\Response;

class RecordingAcceptsTeamInvitations implements AcceptsTeamInvitations
{
    /** @var array<int, string|int> */
    public array $accepted = [];

    public function accept(string | int $invitationId): Response
    {
        $this->accepted[] = $invitationId;

        return new Response('accepted ' . $invitationId);
    }
}
