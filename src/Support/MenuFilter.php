<?php

namespace Arbp\LaravelCrud\Support;

use Arbp\LaravelCrud\Contracts\MenuAccessChecker;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MenuFilter
{
    public function __construct(private readonly Router $router) {}

    /**
     * @param  array<int, mixed>  $groups
     * @return array<int, array<string, mixed>>
     */
    public function filterGroups(array $groups): array
    {
        $user = Auth::user();
        $visibleGroups = [];

        foreach ($groups as $group) {
            if (! is_array($group) || ! $this->allows($group, $user)) {
                continue;
            }

            $group['items'] = $this->filterItems(is_array($group['items'] ?? null) ? $group['items'] : [], $user);

            if ($group['items'] !== []) {
                $visibleGroups[] = $group;
            }
        }

        return $visibleGroups;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function isCurrent(array $item): bool
    {
        foreach ($this->values($item['pattern'] ?? null) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && request()->routeIs($pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function hasActiveDescendant(array $item): bool
    {
        foreach ($item['children'] ?? [] as $child) {
            if (is_array($child) && ($this->isCurrent($child) || $this->hasActiveDescendant($child))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    private function filterItems(array $items, ?Authenticatable $user): array
    {
        $visibleItems = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! $this->allows($item, $user)) {
                continue;
            }

            if (array_key_exists('children', $item)) {
                $item['children'] = $this->filterItems(is_array($item['children']) ? $item['children'] : [], $user);

                if ($item['children'] === []) {
                    continue;
                }
            } elseif (! is_string($item['route'] ?? null) || trim($item['route']) === '') {
                continue;
            }

            $visibleItems[] = $item;
        }

        return $visibleItems;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function allows(array $entry, ?Authenticatable $user): bool
    {
        return $this->allowsAbilities($entry['can'] ?? null, $user)
            && $this->allowsMiddleware($entry['middleware'] ?? null, $user);
    }

    private function allowsAbilities(mixed $abilities, ?Authenticatable $user): bool
    {
        foreach ($this->values($abilities) as $ability) {
            if (! is_string($ability) || $ability === '' || $user === null) {
                return false;
            }

            try {
                if (! Gate::forUser($user)->allows($ability)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    private function allowsMiddleware(mixed $middleware, ?Authenticatable $user): bool
    {
        foreach ($this->values($middleware) as $name) {
            if (! is_string($name) || trim($name) === '' || $user === null) {
                return false;
            }

            $alias = explode(':', $name, 2)[0];

            if ($alias === 'verified') {
                if (! $this->isVerified($user)) {
                    return false;
                }

                continue;
            }

            $middlewareClass = $this->router->getMiddleware()[$alias] ?? $alias;

            if (! is_string($middlewareClass) || ! class_exists($middlewareClass)) {
                return false;
            }

            if (is_a($middlewareClass, EnsureEmailIsVerified::class, true)) {
                if (! $this->isVerified($user)) {
                    return false;
                }

                continue;
            }

            try {
                $checker = app($middlewareClass);

                if (! $checker instanceof MenuAccessChecker || ! $checker->allowsMenu($user)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    private function isVerified(Authenticatable $user): bool
    {
        return ! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail();
    }

    /**
     * @return array<int, mixed>
     */
    private function values(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }
}
