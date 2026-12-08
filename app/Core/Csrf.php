<?php

declare(strict_types=1);

namespace DarkCert\Core;

/** Token anti-CSRF por sesión. Lo exige el App para TODO POST. */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf', $token);
        }
        return $token;
    }

    public static function valid(string $submitted): bool
    {
        $token = Session::get('_csrf');
        return is_string($token) && $submitted !== '' && hash_equals($token, $submitted);
    }
}
