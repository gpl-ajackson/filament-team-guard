<?php

namespace Filament\Jetstream\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Jetstream\Contracts\AcceptsTeamInvitations;
use Filament\Jetstream\Http\Controllers\AcceptTeamInvitationController;
use Filament\Jetstream\JetstreamPlugin;
use Filament\Jetstream\Tests\Support\RecordingAcceptsTeamInvitations;
use Filament\Jetstream\Tests\TestCase;
use Filament\Panel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\Serializers\Native;
use Laravel\SerializableClosure\Serializers\Signed;
use Laravel\SerializableClosure\Support\SelfReference;
use Laravel\SerializableClosure\UnsignedSerializableClosure;

/**
 * The accept route must keep working after `php artisan route:cache`.
 *
 * Laravel caches closure routes as serialized closures and unserializes them
 * with an `allowed_classes` list. A closure that captured the plugin came back
 * holding `__PHP_Incomplete_Class`, so accepting an invitation threw in any
 * app with cached routes.
 */
class AcceptTeamInvitationRouteTest extends TestCase
{
    protected function registerPanel(JetstreamPlugin $plugin): Panel
    {
        app()->forgetInstance(Panel::class);

        $panel = Panel::make()
            ->default()
            ->id('test')
            ->path('test')
            ->login()
            ->plugins([$plugin]);

        Filament::registerPanel($panel);
        Filament::setCurrentPanel($panel);

        // Panel routes are registered when the router boots; register them now
        // because the panel is created after the application booted.
        RouteFacade::middleware('web')->group(function () use ($panel): void {
            foreach ($panel->getRoutes() as $routes) {
                $routes($panel);
            }
        });

        return $panel;
    }

    protected function acceptRoute(): Route
    {
        $route = collect(RouteFacade::getRoutes()->getRoutes())
            ->first(fn (Route $route): bool => str_ends_with((string) $route->getName(), 'team-invitations.accept'));

        $this->assertNotNull($route, 'The team invitation accept route is not registered.');

        return $route;
    }

    /**
     * Run a route the way it runs from a route cache.
     */
    protected function runAsCached(Route $route, string | int $invitation): mixed
    {
        $cached = clone $route;
        $cached->prepareForSerialization();
        $cached->setRouter(app('router'))->setContainer(app());

        // Newer Laravel releases unserialize cached closures with this
        // `allowed_classes` list (see Route::runCallable()). Apply it here too,
        // so the test matches production whichever framework version runs it.
        $uses = $cached->getAction('uses');

        if (is_string($uses) && str_starts_with($uses, 'O:')) {
            $closure = unserialize($uses, ['allowed_classes' => [
                SerializableClosure::class,
                UnsignedSerializableClosure::class,
                Native::class,
                Signed::class,
                SelfReference::class,
            ]])->getClosure();

            $cached->setAction(array_merge($cached->getAction(), ['uses' => $closure]));
        }

        $cached->bind(Request::create('/' . str_replace('{invitation}', (string) $invitation, $route->uri())));

        return $cached->run();
    }

    public function test_accept_route_uses_a_controller_not_a_closure(): void
    {
        $this->registerPanel(JetstreamPlugin::make()->teams());

        $this->assertSame(
            AcceptTeamInvitationController::class . '@__invoke',
            $this->acceptRoute()->getAction('uses'),
        );
    }

    public function test_accept_route_works_from_route_cache_with_contract_binding(): void
    {
        $recorder = new RecordingAcceptsTeamInvitations;
        $this->app->instance(AcceptsTeamInvitations::class, $recorder);

        $this->registerPanel(JetstreamPlugin::make()->teams());

        $response = $this->runAsCached($this->acceptRoute(), 42);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('accepted 42', $response->getContent());
        $this->assertSame(['42'], array_map('strval', $recorder->accepted));
    }

    public function test_accept_route_works_from_route_cache_with_custom_closure(): void
    {
        $this->registerPanel(
            JetstreamPlugin::make()->teams(
                acceptTeamInvitation: fn (string | int $invitationId) => new Response('custom ' . $invitationId),
            ),
        );

        $response = $this->runAsCached($this->acceptRoute(), 7);

        $this->assertSame('custom 7', $response->getContent());
    }
}
