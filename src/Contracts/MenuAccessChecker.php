<?php

namespace Arbp\LaravelCrud\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface MenuAccessChecker
{
    public function allowsMenu(Authenticatable $user): bool;
}
