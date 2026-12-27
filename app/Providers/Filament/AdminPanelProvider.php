<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Home;
use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Support\Workspace;
use App\Filament\Support\WorkspaceSearch;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile()
            ->multiFactorAuthentication(config('auth.admin_mfa') ? [AppAuthentication::make()] : [], isRequired: (bool) config('auth.admin_mfa'))
            ->brandName('FIFA Bot')
            ->brandLogo(fn () => view('filament.brand'))
            ->homeUrl(fn () => Home::getUrl())
            ->colors(['primary' => Color::hex('#6d28d9'), 'gray' => Color::hex('#716783')])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // One sidebar holds search, navigation and account; no second bar on top.
            ->topbar(false)
            ->sidebarWidth('15.5rem')
            ->maxContentWidth(Width::Full)
            ->globalSearch(WorkspaceSearch::class, GlobalSearchPosition::Sidebar)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => Workspace::navigation($builder))
            ->spa()
            ->bootUsing(fn () => Table::configureUsing(fn (Table $table): Table => $table
                ->paginationPageOptions([10, 25, 50])
                ->filtersTriggerAction(fn (Action $action): Action => $action
                    ->button()->label('Filter')->color('gray')
                    ->extraAttributes(fn (): array => ['data-active-filters' => $table->getActiveFiltersCount()]))))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.partials.head'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.partials.new-campaign'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View => view('filament.partials.section-tabs'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.partials.phone-bar'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.partials.login-aside'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Home::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
