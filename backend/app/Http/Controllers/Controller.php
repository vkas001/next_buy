<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    use AuthorizesRequests;
    use ValidatesRequests;

    protected function authorizeAuthenticated(string $ability, mixed $arguments = []): void
    {
        if (request()?->user() || Auth::check()) {
            $this->authorize($ability, $arguments);
        }
    }
}
