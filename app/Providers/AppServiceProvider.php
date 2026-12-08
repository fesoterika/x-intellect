<?php

namespace App\Providers;

use App\Models\HeaderLogo;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Observers\MediaObserver;
use App\Observers\PageObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Page::observe(PageObserver::class);
        Media::observe(MediaObserver::class);

        // Отдельные права администратора (редиректы, меню, пользователи)
        Gate::define('admin', fn ($user) => $user->isAdmin());

        // Навигация из таблицы menu_items — доступна во всех публичных шаблонах.
        // Шапка — корневые пункты с детьми (выпадающие подменю), футер плоский.
        // Composer срабатывает на КАЖДЫЙ site.*-шаблон (включая partial'ы),
        // поэтому меню берётся из кеша с мемоизацией в рамках запроса.
        View::composer('site.*', function ($view) {
            $view->with('headerMenu', MenuItem::tree('header'))
                ->with('footerMenu', MenuItem::tree('footer'));
        });

        View::composer('layouts.site', fn ($view) => $view->with('headerLogo', HeaderLogo::current()));
    }
}
