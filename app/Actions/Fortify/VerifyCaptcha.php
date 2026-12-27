<?php

namespace App\Actions\Fortify;

use App\Services\Captcha;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Login pipeline step: the visitor must have solved the CAPTCHA before the password is even checked. */
class VerifyCaptcha
{
    public function __construct(private Captcha $captcha) {}

    public function handle(Request $request, callable $next)
    {
        if (! $this->captcha->passes($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'captcha' => __('Please confirm you are not a robot and try again.'),
            ]);
        }

        return $next($request);
    }
}
