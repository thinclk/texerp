<?php

namespace App\Modules\Core;

use App\Models\User;
use App\Modules\Core\Http\Middleware\EnsurePasswordIsChanged;
use App\Modules\Core\Http\Middleware\EnsureSessionIsCurrent;
use App\Modules\Core\Http\Middleware\EnsureUserIsActive;
use App\Modules\Core\Http\Middleware\SetUserLocale;
use App\Modules\Core\Livewire as Components;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Navigation\NavItem;
use App\Modules\Core\Policies\AuditLogPolicy;
use App\Modules\Core\Policies\RolePolicy;
use App\Modules\Core\Policies\UserPolicy;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\PrivilegeGuard;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class CoreServiceProvider extends ServiceProvider
{
    /** Livewire components owned by this module: alias => class. */
    private const COMPONENTS = [
        'core.users.index' => Components\Users\Index::class,
        'core.users.form' => Components\Users\Form::class,
        'core.users.show' => Components\Users\Show::class,
        'core.roles.index' => Components\Roles\Index::class,
        'core.roles.show' => Components\Roles\Show::class,
        'core.permissions.overview' => Components\Permissions\Overview::class,
        'core.audit.index' => Components\Audit\Index::class,
        'core.settings.index' => Components\Settings\Index::class,
        'core.account.profile' => Components\Account\Profile::class,
        'core.account.password' => Components\Account\ChangePassword::class,
        'core.account.appearance' => Components\Account\Appearance::class,
    ];

    public function register(): void
    {
        // Registered when the Gate is first resolved, i.e. BEFORE spatie/laravel-permission adds its own
        // "before" check, so these deny rules run first (the first non-null result wins).
        $this->callAfterResolving(GateContract::class, function (GateContract $gate) {
            $gate->before(function (User $user, string $ability) {
                // Accounts that are not active, or that still owe a password change, are denied everything.
                if (! $user->isActive() || $user->must_change_password) {
                    return false;
                }

                // Super Administrators (a protected role) pass every check.
                return $user->isSuperAdmin() ? true : null;
            });
        });

        $this->app->singleton(NavigationRegistry::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(PrivilegeGuard::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('active', EnsureUserIsActive::class);
        $router->aliasMiddleware('session.current', EnsureSessionIsCurrent::class);
        $router->aliasMiddleware('password.changed', EnsurePasswordIsChanged::class);
        $router->aliasMiddleware('locale', SetUserLocale::class);

        Livewire::addPersistentMiddleware([EnsureUserIsActive::class, EnsureSessionIsCurrent::class, AuthenticateSession::class, EnsurePasswordIsChanged::class, SetUserLocale::class]);
        foreach (self::COMPONENTS as $alias => $class) {
            Livewire::component($alias, $class);
        }

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        // Reset links point at our named route.
        ResetPassword::createUrlUsing(fn ($user, string $token) => route('core.auth.reset-password', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        Route::middleware('web')->group(__DIR__.'/routes.php');

        $this->registerNavigation($this->app->make(NavigationRegistry::class));
    }

    private function registerNavigation(NavigationRegistry $nav): void
    {
        $nav->register(
            new NavItem('home', 'Home', 'home', 'core.home', 'Workspace', order: 10),

            new NavItem('users', 'Users', 'users', 'core.users.index', 'Administration', order: 10, permission: 'core.users.view', active: 'core.users.*'),
            new NavItem('roles', 'Roles', 'shield', 'core.roles.index', 'Administration', order: 20, permission: 'core.roles.view', active: 'core.roles.*'),
            new NavItem('role-permissions', 'Role Permissions', 'key', 'core.permissions.index', 'Administration', order: 30, permission: 'core.permissions.view'),
            new NavItem('activity-log', 'Activity Log', 'clipboard', 'core.audit.index', 'Administration', order: 40, permission: 'core.audit.view'),
            new NavItem('settings', 'System Settings', 'cog', 'core.settings.index', 'Administration', order: 50, permission: 'core.settings.view'),

            new NavItem('profile', 'My Profile', 'user', 'core.account.profile', 'Account', order: 10),
            new NavItem('password', 'Change Password', 'lock', 'core.account.password', 'Account', order: 20),
            new NavItem('appearance', 'Appearance', 'sun', 'core.account.appearance', 'Account', order: 30),
            new NavItem('sign-out', 'Sign Out', 'logout', 'core.auth.logout', 'Account', order: 99, method: 'post'),
        );
    }
}
